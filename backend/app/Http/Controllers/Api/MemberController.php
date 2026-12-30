<?php

namespace App\Http\Controllers\Api;

use App\Helpers\FamilyScopeHelper;
use App\Helpers\PermissionHelper;
use App\Helpers\WalletHelper;
use App\Http\Controllers\Controller;
use App\Models\CreditRequest;
use App\Models\Grade;
use App\Models\Member;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class MemberController extends Controller
{
    public function index(Request $request)
    {
        $authUser = $request->user();
        if (!$authUser) {
            return response()->json(['message' => 'Unauthenticated.'], 401);
        }

        $query = Member::with('user:id,mobile,address');

        $isVolunteer = $authUser->role === 'volunteer';

        if ($authUser->role === 'admin') {
            // Credits/transactions/schedules UIs need member names even without members.view.
            if ($response = PermissionHelper::requireAnyAdminPermission($request, [
                'members.view',
                'credits.view',
                'transactions.view',
                'schedules.view',
                'trainings.view',
                'approvals.view',
                'league_groups.view',
                'fixtures.view',
            ])) {
                return $response;
            }
        } elseif ($isVolunteer) {
            // Volunteers manage trainings and need a club-wide roster for name resolution.
            // Wallet/financial fields are redacted below — not a full admin directory dump.
        } else {
            // Members only ever see their own family (themselves + linked juniors).
            $query->whereIn('id', FamilyScopeHelper::familyMemberIds($authUser));
        }

        if ($search = trim((string) $request->query('search', ''))) {
            $like = '%' . $search . '%';
            $query->where(function ($q) use ($like) {
                $q->where('first_name', 'like', $like)
                    ->orWhere('last_name', 'like', $like)
                    ->orWhereRaw("CONCAT(COALESCE(first_name, ''), ' ', COALESCE(last_name, '')) LIKE ?", [$like])
                    ->orWhere('bi_member_id', 'like', $like)
                    ->orWhere('nickname', 'like', $like);
            });
        }

        // Non-zero balances first, then name (numeric-aware via natural DB order on first/last)
        // Volunteers get name-first ordering only (balances are redacted from the payload).
        if ($isVolunteer) {
            $query->orderBy('first_name')->orderBy('last_name');
        } else {
            $query->orderByRaw('CASE WHEN credit != 0 THEN 0 ELSE 1 END')
                ->orderBy('first_name')
                ->orderBy('last_name');
        }

        if ($request->filled('limit')) {
            $query->limit(max(1, min((int) $request->query('limit'), 100)));
        }

        $members = $query->get();

        return response()->json($members->map(function ($m) use ($isVolunteer) {
            $row = $this->formatMember($m);
            if ($isVolunteer) {
                $row['credit'] = 0.0;
                $row['skipCreditConsumption'] = false;
                $row['applyDiscount'] = false;
            }
            return $row;
        }));
    }

    public function store(Request $request)
    {
        if ($response = PermissionHelper::denyAdminUnless($request, 'members.create')) {
            return $response;
        }

        $user = $request->user();
        $isAdmin = $user && $user->role === 'admin';
        $createLogin = $request->boolean('createLogin') && $isAdmin;

        $memberRules = [
            'firstName' => 'required|string|max:255',
            'lastName' => 'required|string|max:255',
            'dob' => 'required|date',
            'email' => 'required|email|max:255',
            'sex' => 'required|in:male,female',
            'memberType' => 'required|in:adult,junior',
            'membership' => $isAdmin ? 'required|boolean' : 'sometimes|boolean',
            'trainingEligible' => 'sometimes|boolean',
            'playEligible' => 'sometimes|boolean',
            'skipCreditConsumption' => 'sometimes|boolean',
            'applyDiscount' => 'sometimes|boolean',
            'grade' => [
                'required',
                'string',
                \Illuminate\Validation\Rule::exists('grades', 'name')->where(function ($query) use ($request) {
                    $query->where('type', $request->memberType);
                })
            ],
            'biMemberId' => 'nullable|string',
            'mobile' => 'nullable|string|max:20',
            'nickname' => 'nullable|string|max:255',
            'status' => $isAdmin
                ? 'required|in:active,disabled,pending,rejected'
                : 'sometimes|in:active,disabled,pending,rejected',
            'parentMemberId' => ($isAdmin && $request->memberType === 'junior')
                ? 'required|string|exists:members,id'
                : 'nullable|string|exists:members,id',
        ];

        if ($isAdmin && $request->memberType === 'junior') {
            $parentCheck = Member::find($request->input('parentMemberId'));
            if (!$request->filled('parentMemberId') || !$parentCheck) {
                return response()->json([
                    'message' => 'A parent adult member is required when member type is junior.',
                    'errors' => ['parentMemberId' => ['A parent adult member is required when member type is junior.']],
                ], 422);
            }
            if ($parentCheck->member_type !== 'adult') {
                return response()->json(['message' => 'Parent must be an adult member.'], 422);
            }
        }

        $biMemberId = trim((string) ($request->input('biMemberId') ?? ''));
        $biMemberId = $biMemberId !== '' ? $biMemberId : null;

        // Before creating a member, check for an existing active member with the same email
        if ($request->memberType === 'adult') {
            $existingActive = Member::where('email', $request->email)
                ->where('status', 'active')
                ->exists();
            if ($existingActive) {
                return response()->json([
                    'message' => 'An active member with this email already exists.',
                ], 422);
            }
            if ($request->filled('userId')) {
                $hasAdult = Member::where('user_id', $request->userId)
                    ->where('member_type', 'adult')
                    ->exists();
                if ($hasAdult) {
                    return response()->json([
                        'message' => 'This user already has an active adult member record.',
                    ], 422);
                }
            }
        } elseif ($request->memberType === 'junior') {
            $parentId = $request->input('parentMemberId');
            $parent = $parentId ? Member::find($parentId) : ($user ? Member::where('user_id', $user->id)->where('member_type', 'adult')->first() : null);
            $juniorEmail = $request->email ?: ($user->email ?? '');
            if (!empty($juniorEmail)) {
                $conflict = Member::where('email', $juniorEmail)
                    ->where('status', 'active');
                if ($parent) {
                    $conflict->where('id', '!=', $parent->id)
                        ->where(function ($q) use ($parent) {
                            $q->whereNull('parent_member_id')
                              ->orWhere('parent_member_id', '!=', $parent->id);
                        });
                }
                if ($conflict->exists()) {
                    return response()->json([
                        'message' => 'An active member with this email already exists.',
                    ], 422);
                }
            }
        }

        if ($createLogin) {
            if ($request->filled('email')) {
                User::releaseOrphanedMemberEmail((string) $request->email);
            }

            $request->validate(array_merge($memberRules, [
                'password' => 'required|string|min:6',
                'mobile' => 'required|string|max:20',
                'address' => 'required|string',
                'email' => 'required|email|max:255|unique:users,email',
            ]));

            $member = DB::transaction(function () use ($request, $biMemberId) {
                $parentId = $request->input('parentMemberId');
                $parent = $parentId ? Member::find($parentId) : null;
                if ($request->memberType === 'junior' && $parent && $parent->member_type !== 'adult') {
                    abort(response()->json(['message' => 'Parent must be an adult member.'], 422));
                }

                // Juniors with a parent share the parent's login account (no separate login)
                if ($request->memberType === 'junior' && $parent && $parent->user_id) {
                    try {
                        return Member::create([
                            'id' => 'm_' . Str::random(8),
                            'user_id' => $parent->user_id,
                            'parent_member_id' => $parent->id,
                            'first_name' => $request->firstName,
                            'last_name' => $request->lastName,
                            'dob' => $request->dob,
                            'email' => $request->email,
                            'mobile' => $request->mobile ?? '',
                            'sex' => $request->sex,
                            'member_type' => 'junior',
                            'membership' => $request->membership,
                            'training_eligible' => $this->resolveTrainingEligible($request),
                            'play_eligible' => $this->resolvePlayEligible($request),
                            'grade' => $request->grade,
                            'bi_member_id' => $biMemberId,
                            'nickname' => $request->nickname,
                            'status' => $request->status,
                            'credit' => 0.00,
                            'skip_credit_consumption' => $request->has('skipCreditConsumption') ? $request->boolean('skipCreditConsumption') : false,
                            'apply_discount' => $request->has('applyDiscount') ? $request->boolean('applyDiscount') : false,
                        ]);
                    } catch (\Illuminate\Database\QueryException $e) {
                        abort(response()->json(['message' => 'An active member with this email already exists.'], 422));
                    }
                }

                $user = User::create([
                    'id' => 'u_' . Str::random(8),
                    'first_name' => $request->firstName,
                    'last_name' => $request->lastName,
                    'sex' => $request->sex,
                    'dob' => $request->dob,
                    'email' => $request->email,
                    'mobile' => $request->mobile,
                    'address' => $request->address,
                    'password' => Hash::make($request->password),
                    'role' => 'member',
                    'status' => 'active',
                ]);

                try {
                    return Member::create([
                        'id' => 'm_' . Str::random(8),
                        'user_id' => $user->id,
                        'parent_member_id' => $request->memberType === 'junior' ? $parentId : null,
                        'first_name' => $request->firstName,
                        'last_name' => $request->lastName,
                        'dob' => $request->dob,
                        'email' => $request->email,
                        'mobile' => $request->mobile ?? '',
                        'sex' => $request->sex,
                        'member_type' => $request->memberType,
                        'membership' => $request->has('membership') ? $request->boolean('membership') : ($request->memberType === 'adult'),
                        'training_eligible' => $this->resolveTrainingEligible($request),
                        'play_eligible' => $this->resolvePlayEligible($request),
                        'grade' => $request->grade,
                        'bi_member_id' => $biMemberId,
                        'nickname' => $request->nickname,
                        'status' => $request->status,
                        'credit' => 0.00,
                        'skip_credit_consumption' => $request->has('skipCreditConsumption') ? $request->boolean('skipCreditConsumption') : false,
                        'apply_discount' => $request->has('applyDiscount') ? $request->boolean('applyDiscount') : false,
                    ]);
                } catch (\Illuminate\Database\QueryException $e) {
                    abort(response()->json(['message' => 'An active member with this email already exists.'], 422));
                }
            });
        } else {
            $request->validate(array_merge($memberRules, [
                'userId' => ($isAdmin && $request->memberType !== 'junior') ? 'required|string' : 'nullable|string',
            ]));

            // Members may only add juniors under their own account (pending approval).
            if (!$isAdmin) {
                if ($request->memberType !== 'junior') {
                    return response()->json([
                        'message' => 'Members can only register junior family members.',
                    ], 422);
                }

                $dobFormatted = \Carbon\Carbon::parse($request->dob)->format('Y-m-d');
                $firstNameTrimmed = mb_strtolower(trim($request->firstName));
                $lastNameTrimmed = mb_strtolower(trim($request->lastName));

                $duplicateExists = Member::where('member_type', 'junior')
                    ->whereRaw('LOWER(TRIM(first_name)) = ?', [$firstNameTrimmed])
                    ->whereRaw('LOWER(TRIM(last_name)) = ?', [$lastNameTrimmed])
                    ->whereDate('dob', $dobFormatted)
                    ->exists();

                if ($duplicateExists) {
                    return response()->json([
                        'message' => 'This junior is already registered under another member. Duplicate registration is not allowed.',
                    ], 422);
                }

                $parent = Member::where('user_id', $user->id)
                    ->where('member_type', 'adult')
                    ->orderBy('created_at')
                    ->first();

                try {
                    $member = Member::create([
                        'id' => 'm_' . Str::random(8),
                        'user_id' => $user->id,
                        'parent_member_id' => $parent?->id,
                        'first_name' => $request->firstName,
                        'last_name' => $request->lastName,
                        'dob' => $request->dob,
                        'email' => $request->email ?: ($user->email ?? ''),
                        'mobile' => $request->mobile ?? ($user->mobile ?? ''),
                        'sex' => $request->sex,
                        'member_type' => 'junior',
                        'membership' => false,
                        'training_eligible' => false,
                        'play_eligible' => false,
                        'grade' => $request->grade,
                        'bi_member_id' => $biMemberId,
                        'nickname' => $request->nickname,
                        'status' => 'pending',
                        'credit' => 0.00,
                        'skip_credit_consumption' => false,
                        'apply_discount' => false,
                    ]);
                } catch (\Illuminate\Database\QueryException $e) {
                    return response()->json([
                        'message' => 'An active member with this email already exists.',
                    ], 422);
                }

                return response()->json($this->formatMember($member), 201);
            }

            $parentId = $request->input('parentMemberId');
            $parent = $parentId ? Member::find($parentId) : null;
            $userId = $request->userId;
            if ($request->memberType === 'junior' && $parent && $parent->user_id) {
                $userId = $parent->user_id;
            }

            try {
                $member = Member::create([
                    'id' => 'm_' . Str::random(8),
                    'user_id' => $userId,
                    'parent_member_id' => $request->memberType === 'junior' ? ($parentId ?: null) : null,
                    'first_name' => $request->firstName,
                    'last_name' => $request->lastName,
                    'dob' => $request->dob,
                    'email' => $request->email,
                    'mobile' => $request->mobile ?? '',
                    'sex' => $request->sex,
                    'member_type' => $request->memberType,
                    'membership' => $request->has('membership') ? $request->boolean('membership') : ($request->memberType === 'adult'),
                    'training_eligible' => $this->resolveTrainingEligible($request),
                    'play_eligible' => $this->resolvePlayEligible($request),
                    'grade' => $request->grade,
                    'bi_member_id' => $biMemberId,
                    'nickname' => $request->nickname,
                    'status' => $request->status,
                    'credit' => 0.00,
                    'skip_credit_consumption' => $request->has('skipCreditConsumption') ? $request->boolean('skipCreditConsumption') : false,
                    'apply_discount' => $request->has('applyDiscount') ? $request->boolean('applyDiscount') : false,
                ]);
            } catch (\Illuminate\Database\QueryException $e) {
                return response()->json([
                    'message' => 'An active member with this email already exists.',
                ], 422);
            }
        }

        // Optional initial credit (admin only) — seed via ledger, never silent ignore.
        if ($isAdmin && $request->filled('credit') && (float) $request->credit > 0) {
            $this->seedInitialCredit($member, (float) $request->credit);
            $member->refresh();
        }

        return response()->json($this->formatMember($member), 201);
    }

    /**
     * Apply an opening wallet balance with a matching credit ledger entry.
     * Juniors credit the parent wallet; junior credit column stays 0.
     */
    private function seedInitialCredit(Member $member, float $amount): void
    {
        if ($amount <= 0) {
            return;
        }

        DB::transaction(function () use ($member, $amount) {
            $wallet = WalletHelper::resolveMember($member);
            $fresh = Member::where('id', $wallet->id)->lockForUpdate()->first();
            if (!$fresh) {
                return;
            }

            $fresh->credit = round((float) $fresh->credit + $amount, 2);
            $fresh->save();

            $cr = CreditRequest::create([
                'id' => 'c_' . Str::random(8),
                'member_id' => $member->id,
                'type' => 'credit',
                'amount' => $amount,
                'date' => now()->toDateString(),
                'status' => 'approved',
                'reason' => 'Initial credit on member create',
            ]);

            Transaction::create([
                'id' => 't_' . Str::random(8),
                'member_id' => $fresh->id,
                'credit_request_id' => $cr->id,
                'type' => 'credit',
                'amount' => $amount,
                'description' => 'Initial credit on member create',
                'date' => now(),
            ]);
        });
    }

    public function update(Request $request, $id)
    {
        if ($response = PermissionHelper::denyAdminUnless($request, 'members.edit')) {
            return $response;
        }

        $member = Member::findOrFail($id);
        $user = $request->user();
        $isAdmin = $user && $user->role === 'admin';

        if (!$isAdmin && !FamilyScopeHelper::ownsMember($user, (string) $member->id)) {
            return response()->json(['message' => 'Unauthorized.'], 403);
        }

        $originalUserId = $member->user_id;
        $originalType = strtolower((string) $member->member_type);

        $data = [];
        // Fields any owner (member or admin) may change.
        if ($request->has('dob')) $data['dob'] = $request->dob;
        if ($request->has('mobile')) $data['mobile'] = $request->mobile;
        if ($request->has('sex')) $data['sex'] = $request->sex;
        if ($request->has('nickname')) $data['nickname'] = $request->nickname;

        // Identity / club-managed fields are admin-only.
        if ($isAdmin) {
            if ($request->has('firstName')) $data['first_name'] = $request->firstName;
            if ($request->has('lastName')) $data['last_name'] = $request->lastName;
            if ($request->has('email')) $data['email'] = $request->email;
            if ($request->has('grade')) $data['grade'] = $request->grade;
            if ($request->has('biMemberId')) {
                $bi = trim((string) ($request->biMemberId ?? ''));
                $data['bi_member_id'] = $bi !== '' ? $bi : null;
            }
        }

        $newType = $originalType;
        if ($isAdmin && $request->has('memberType')) {
            $newType = strtolower((string) $request->memberType);
            if (!in_array($newType, ['adult', 'junior'], true)) {
                return response()->json(['message' => 'Invalid member type.'], 422);
            }
            $data['member_type'] = $newType;
        }

        if ($isAdmin) {
            if ($request->has('membership')) $data['membership'] = $request->boolean('membership');
            if ($request->has('trainingEligible')) $data['training_eligible'] = $request->boolean('trainingEligible');
            if ($request->has('playEligible')) $data['play_eligible'] = $request->boolean('playEligible');
            if ($request->has('status')) {
                if (!in_array($request->status, ['active', 'disabled', 'pending', 'rejected'], true)) {
                    return response()->json(['message' => 'Invalid status.'], 422);
                }
                $data['status'] = $request->status;
            }
            // NOTE: wallet balance is intentionally NOT editable here. Balance changes
            // must go through credit-requests so every change has a ledger entry.
            if ($request->has('skipCreditConsumption')) $data['skip_credit_consumption'] = $request->boolean('skipCreditConsumption');
            if ($request->has('applyDiscount')) $data['apply_discount'] = $request->boolean('applyDiscount');

            // Parent link applies to juniors only
            if ($newType === 'junior') {
                $parentId = $request->has('parentMemberId')
                    ? ($request->input('parentMemberId') ?: null)
                    : $member->parent_member_id;

                if (!$parentId) {
                    return response()->json([
                        'message' => 'A parent adult member is required when member type is junior.',
                    ], 422);
                }

                $parent = Member::find($parentId);
                if (!$parent || $parent->member_type !== 'adult') {
                    return response()->json(['message' => 'Parent must be an adult member.'], 422);
                }
                if ($parent->id === $member->id) {
                    return response()->json(['message' => 'A member cannot be their own parent.'], 422);
                }

                $data['parent_member_id'] = $parent->id;
                // Move any adult wallet balance to the parent before zeroing junior credit
                if ($originalType === 'adult') {
                    $priorCredit = (float) $member->credit;
                    if (abs($priorCredit) > 0.00001) {
                        $parent->credit = round((float) $parent->credit + $priorCredit, 2);
                        $parent->save();
                    }
                }
                $data['credit'] = 0.00;
                if ($parent->user_id) {
                    $data['user_id'] = $parent->user_id;
                }
                // Junior email should follow the parent account email when available
                if ($parent->email) {
                    $data['email'] = $parent->email;
                } elseif ($parent->user_id) {
                    $parentUser = User::find($parent->user_id);
                    if ($parentUser?->email) {
                        $data['email'] = $parentUser->email;
                    }
                }
            } elseif ($request->has('parentMemberId') || ($request->has('memberType') && $newType === 'adult')) {
                // Adult members are not nested under a parent
                $data['parent_member_id'] = null;
            }
        }

        // Validate grade against the resulting member type when provided
        if (array_key_exists('grade', $data) && $data['grade'] !== null && $data['grade'] !== '') {
            $gradeOk = Grade::where('name', $data['grade'])->where('type', $newType)->exists();
            if (!$gradeOk) {
                return response()->json([
                    'message' => 'Grade must match the member type (' . $newType . ').',
                ], 422);
            }
        }

        $targetEmail = array_key_exists('email', $data) ? $data['email'] : $member->email;
        $targetStatus = array_key_exists('status', $data) ? $data['status'] : $member->status;
        $targetType = $newType;

        // Only re-validate uniqueness when the identity footprint actually changes.
        // Edit forms always re-submit email/status; unchanged values must not block
        // membership or other field updates (especially parents who share email with juniors).
        $emailChanged = array_key_exists('email', $data)
            && strcasecmp(trim((string) $data['email']), trim((string) ($member->email ?? ''))) !== 0;
        $statusChangedToActive = array_key_exists('status', $data)
            && $data['status'] === 'active'
            && $member->status !== 'active';
        $typeChanged = array_key_exists('member_type', $data)
            && strtolower((string) $data['member_type']) !== $originalType;

        if ($targetStatus === 'active' && ($emailChanged || $statusChangedToActive || $typeChanged)) {
            if ($targetType === 'adult') {
                // Match DB unique on active adults, and allow this adult's own juniors
                // to keep sharing the family email without false conflicts.
                $conflict = Member::where('email', $targetEmail)
                    ->where('status', 'active')
                    ->where('id', '!=', $member->id)
                    ->where(function ($q) use ($member) {
                        $q->whereNull('parent_member_id')
                          ->orWhere('parent_member_id', '!=', $member->id);
                    })
                    ->exists();
                if ($conflict) {
                    return response()->json([
                        'message' => 'An active member with this email already exists.',
                    ], 422);
                }
            } else {
                $parentId = isset($data['parent_member_id'])
                    ? $data['parent_member_id']
                    : $member->parent_member_id;
                $parent = $parentId ? Member::find($parentId) : null;
                $conflictQuery = Member::where('email', $targetEmail)
                    ->where('status', 'active')
                    ->where('id', '!=', $member->id);
                if ($parent) {
                    $conflictQuery->where('id', '!=', $parent->id)
                        ->where(function ($q) use ($parent) {
                            $q->whereNull('parent_member_id')
                              ->orWhere('parent_member_id', '!=', $parent->id);
                        });
                }
                if ($conflictQuery->exists()) {
                    return response()->json([
                        'message' => 'An active member with this email already exists.',
                    ], 422);
                }
            }
        }

        try {
            $member->update($data);
        } catch (\Illuminate\Database\QueryException $e) {
            return response()->json([
                'message' => 'An active member with this email already exists.',
            ], 422);
        }

        $member = $member->fresh();

        // Sync login account only for adults that still own that login.
        // Never push profile/email onto a parent user after converting to junior.
        if (
            $isAdmin
            && $member->member_type === 'adult'
            && $member->user_id
            && $member->user_id === $originalUserId
        ) {
            $account = User::find($member->user_id);
            if ($account) {
                $userUpdates = [];
                if ($request->has('firstName')) $userUpdates['first_name'] = $request->firstName;
                if ($request->has('lastName')) $userUpdates['last_name'] = $request->lastName;
                if ($request->has('dob')) $userUpdates['dob'] = $request->dob;
                if ($request->has('email')) $userUpdates['email'] = $request->email;
                if ($request->has('mobile')) $userUpdates['mobile'] = $request->mobile;
                if ($request->has('sex')) $userUpdates['sex'] = $request->sex;
                if ($request->has('password') && !empty($request->password)) {
                    $userUpdates['password'] = Hash::make($request->password);
                }

                if (isset($userUpdates['email'])) {
                    $emailTaken = User::where('email', $userUpdates['email'])
                        ->where('id', '!=', $account->id)
                        ->exists();
                    if ($emailTaken) {
                        return response()->json([
                            'message' => 'This email is already used by another login account.',
                        ], 422);
                    }
                }

                if (!empty($userUpdates)) {
                    $account->update($userUpdates);
                }
            }
        }

        // Keep linked juniors on the parent adult's email (covers email changes and repairs drift).
        if ($isAdmin && $member->member_type === 'adult' && !empty($member->email)) {
            Member::where('parent_member_id', $member->id)
                ->where('email', '!=', $member->email)
                ->update(['email' => $member->email]);
        }

        return response()->json($this->formatMember($member));
    }

    /**
     * Admin: approve a pending junior (activate + optional membership/training/grade).
     */
    public function approve(Request $request, $id)
    {
        if ($response = PermissionHelper::requireAdminPermission($request, 'members.edit')) {
            return $response;
        }

        if ($request->user()?->role !== 'admin') {
            return response()->json(['message' => 'Only admins can approve juniors.'], 403);
        }

        return DB::transaction(function () use ($request, $id) {
            $member = Member::where('id', $id)->lockForUpdate()->firstOrFail();
            if ($member->member_type !== 'junior' || $member->status !== 'pending') {
                return response()->json([
                    'message' => 'Only pending juniors can be approved.',
                ], 422);
            }

            // Block approving a junior whose parent adult registration is still pending approval.
            $parentUser = $member->user_id ? User::find($member->user_id) : null;
            if ($parentUser && $parentUser->status === 'created') {
                return response()->json([
                    'message' => 'Please approve the adult parent account first before approving this junior.',
                ], 422);
            }
            if ($parentUser && $parentUser->status === 'rejected') {
                return response()->json([
                    'message' => 'The adult parent account was rejected. Cannot approve this junior.',
                ], 422);
            }

            // Ensure junior is automatically linked to the approved parent adult member.
            if (!$member->parent_member_id && $member->user_id) {
                $parentAdult = Member::where('user_id', $member->user_id)
                    ->where('member_type', 'adult')
                    ->orderBy('created_at')
                    ->first();
                if ($parentAdult) {
                    $member->parent_member_id = $parentAdult->id;
                    if (!empty($parentAdult->email)) {
                        $member->email = $parentAdult->email;
                    }
                }
            }

            $request->validate([
                'membership' => 'sometimes|boolean',
                'trainingEligible' => 'sometimes|boolean',
                'playEligible' => 'sometimes|boolean',
                'grade' => [
                    'sometimes',
                    'string',
                    \Illuminate\Validation\Rule::exists('grades', 'name')->where('type', 'junior'),
                ],
            ]);

            if (!empty($member->email)) {
                $parent = $member->parent_member_id ? Member::find($member->parent_member_id) : null;
                $conflict = Member::where('email', $member->email)
                    ->where('status', 'active')
                    ->where('id', '!=', $member->id);
                if ($parent) {
                    $conflict->where('id', '!=', $parent->id)
                        ->where(function ($q) use ($parent) {
                            $q->whereNull('parent_member_id')
                              ->orWhere('parent_member_id', '!=', $parent->id);
                        });
                }
                if ($conflict->exists()) {
                    return response()->json([
                        'message' => 'An active member with this email already exists.',
                    ], 422);
                }
            }

            $member->status = 'active';
            if ($request->has('membership')) {
                $member->membership = $request->boolean('membership');
            }
            if ($request->has('trainingEligible')) {
                $member->training_eligible = $request->boolean('trainingEligible');
            }
            if ($request->has('playEligible')) {
                $member->play_eligible = $request->boolean('playEligible');
            }
            if ($request->filled('grade')) {
                $member->grade = $request->grade;
            }
            $member->save();

            return response()->json([
                'message' => 'Junior approved successfully.',
                'member' => $this->formatMember($member),
            ]);
        });
    }

    /**
     * Admin: reject a pending junior.
     */
    public function reject(Request $request, $id)
    {
        if ($response = PermissionHelper::requireAdminPermission($request, 'members.delete')) {
            return $response;
        }

        if ($request->user()?->role !== 'admin') {
            return response()->json(['message' => 'Only admins can reject juniors.'], 403);
        }

        $member = Member::findOrFail($id);
        if ($member->member_type !== 'junior' || $member->status !== 'pending') {
            return response()->json([
                'message' => 'Only pending juniors can be rejected.',
            ], 422);
        }

        $member->status = 'rejected';
        $member->membership = false;
        $member->training_eligible = false;
        $member->play_eligible = false;
        $member->save();

        return response()->json([
            'message' => 'Junior rejected.',
            'member' => $this->formatMember($member),
        ]);
    }

    public function destroy($id)
    {
        if ($response = PermissionHelper::denyAdminUnless(request(), 'members.delete')) {
            return $response;
        }

        $member = Member::findOrFail($id);
        $user = auth()->user();

        // Only admins may delete junior members
        if (strtolower((string) $member->member_type) === 'junior' && (!$user || $user->role !== 'admin')) {
            return response()->json(['message' => 'Only admins can delete junior members.'], 403);
        }

        if ($user->role !== 'admin' && !FamilyScopeHelper::ownsMember($user, (string) $member->id)) {
            return response()->json(['message' => 'Unauthorized.'], 403);
        }

        // Adults who still have juniors cannot be removed by a member (self-delete).
        if (
            $user->role !== 'admin'
            && strtolower((string) $member->member_type) === 'adult'
            && $member->juniorMembers()->exists()
        ) {
            return response()->json([
                'message' => 'Cannot delete a member who still has junior members. Contact an admin.',
            ], 422);
        }

        // Preserve the ledger: refuse deletion when the member (or any junior that would be
        // cascade-deleted with them) has a non-zero balance or any transaction history.
        if ($blockMessage = $this->ledgerDeleteBlockMessage($member)) {
            return response()->json(['message' => $blockMessage], 422);
        }

        DB::transaction(function () use ($member) {
            // Adult delete cascades to linked juniors via Member::deleting
            // (ensures no orphaned juniors; FK alone would null parent_member_id).
            // Member::deleted frees the linked login when no members remain on that account.
            $member->delete();
        });

        return response()->json(['message' => 'Member deleted successfully.']);
    }

    /**
     * Returns a reason string when deleting this member (and any juniors cascade-deleted
     * with them) would destroy ledger data, otherwise null.
     */
    private function ledgerDeleteBlockMessage(Member $member): ?string
    {
        $affectedIds = array_merge(
            [$member->id],
            $member->juniorMembers()->pluck('id')->all()
        );

        if (Member::whereIn('id', $affectedIds)->where('credit', '!=', 0)->exists()) {
            return 'Cannot delete a member with a non-zero wallet balance.';
        }

        if (Transaction::whereIn('member_id', $affectedIds)->exists()) {
            return 'Cannot delete a member that has transaction history.';
        }

        return null;
    }

    public function bulkDelete(Request $request)
    {
        if ($response = PermissionHelper::requireAdminPermission($request, 'members.delete')) {
            return $response;
        }

        if ($request->user()->role !== 'admin') {
            return response()->json(['message' => 'Unauthorized.'], 403);
        }

        $data = $request->validate([
            'ids' => 'required|array|min:1',
            'ids.*' => 'required|string',
        ]);

        $ids = array_values(array_unique($data['ids']));
        $deleted = 0;

        foreach (Member::whereIn('id', $ids)->get() as $candidate) {
            if ($blockMessage = $this->ledgerDeleteBlockMessage($candidate)) {
                return response()->json([
                    'message' => $candidate->name . ': ' . $blockMessage,
                ], 422);
            }
        }

        DB::transaction(function () use ($ids, &$deleted) {
            // Prefer deleting adults first so cascade removes juniors in one pass
            // and we do not double-count ids that were already cascade-deleted.
            $members = Member::whereIn('id', $ids)
                ->orderByRaw("CASE WHEN member_type = 'adult' THEN 0 ELSE 1 END")
                ->get();
            foreach ($members as $member) {
                if (!Member::whereKey($member->id)->exists()) {
                    continue;
                }
                $member->delete();
                $deleted++;
            }
        });

        return response()->json([
            'message' => "Successfully deleted {$deleted} member(s).",
            'deletedCount' => $deleted,
        ]);
    }

    public function nextBiMemberId()
    {
        $members = Member::whereNotNull('bi_member_id')->get();
        
        $maxNum = 0;
        $padding = 3;
        
        foreach ($members as $member) {
            if (preg_match('/BI[-\s]?(\d+)/i', $member->bi_member_id, $matches)) {
                $num = (int)$matches[1];
                if ($num > $maxNum) {
                    $maxNum = $num;
                    $padding = max($padding, strlen($matches[1]));
                }
            }
        }
        
        $nextNum = $maxNum + 1;
        $nextId = 'BI' . str_pad($nextNum, $padding, '0', STR_PAD_LEFT);
        
        return response()->json(['nextBiMemberId' => $nextId]);
    }

    public function loginAs(Request $request, $id)
    {
        if ($response = PermissionHelper::requireAdminPermission($request, 'members.edit')) {
            return $response;
        }

        // Only admin role can impersonate
        if ($request->user()->role !== 'admin') {
            return response()->json(['message' => 'Unauthorized.'], 403);
        }

        $member = Member::findOrFail($id);
        
        if (!$member->user_id) {
            return response()->json(['message' => 'This member does not have a user account.'], 422);
        }

        $user = User::findOrFail($member->user_id);

        if ($user->role === 'admin') {
            logger()->warning('Blocked admin attempt to impersonate an admin account.', [
                'admin_user_id' => $request->user()->id,
                'target_user_id' => $user->id,
                'member_id' => $member->id,
            ]);
            return response()->json(['message' => 'Cannot log in as an admin account.'], 403);
        }

        if ($user->status !== 'active') {
            return response()->json(['message' => 'User account is not active.'], 422);
        }

        $admin = $request->user();

        logger()->info('Admin impersonation (login-as) started.', [
            'admin_user_id' => $admin->id,
            'target_user_id' => $user->id,
            'member_id' => $member->id,
        ]);

        $token = $user->createToken('impersonation:' . $admin->id, ['*'], now()->addHours(24))->plainTextToken;

        return response()->json([
            'token' => $token,
            'user' => [
                'id' => $user->id,
                'firstName' => $user->first_name,
                'lastName' => $user->last_name,
                'nickname' => $member->nickname ?? $user->nickname,
                'sex' => $user->sex,
                'dob' => $user->dob,
                'email' => $user->email,
                'mobile' => $user->mobile,
                'address' => $user->address,
                'role' => $user->role,
                'status' => $user->status,
                'createdAt' => $user->created_at->toISOString(),
            ],
            'impersonation' => [
                'isImpersonating' => true,
                'adminId' => $admin->id,
                'adminName' => $admin->name,
                'adminEmail' => $admin->email,
            ],
        ]);
    }

    public function exitLoginAs(Request $request)
    {
        $token = $request->user()->currentAccessToken();

        if (!$token || !str_starts_with($token->name, 'impersonation:')) {
            return response()->json([
                'message' => 'No active impersonation session found.'
            ], 403);
        }

        $adminId = \Illuminate\Support\Str::after($token->name, 'impersonation:');
        $admin = User::with('adminRole')->find($adminId);

        // Securely revoke the temporary impersonation token
        $token->delete();

        logger()->info('Admin impersonation ended.', [
            'admin_user_id' => $adminId,
            'target_user_id' => $request->user()->id,
        ]);

        if (!$admin || $admin->role !== 'admin' || $admin->status !== 'active') {
            return response()->json([
                'message' => 'Admin account is no longer active.',
                'adminActive' => false,
            ], 403);
        }

        return response()->json([
            'message' => 'Impersonation session ended successfully.',
            'adminActive' => true,
            'admin' => [
                'id' => $admin->id,
                'name' => $admin->name,
                'email' => $admin->email,
            ],
        ]);
    }

    private function formatMember(Member|\stdClass $m)
    {
        $mobile = $m->mobile ?? null;
        if (empty($mobile) && $m instanceof Member && $m->relationLoaded('user') && $m->user) {
            $mobile = $m->user->mobile;
        } elseif (empty($mobile) && $m instanceof Member && $m->user_id) {
            $mobile = User::where('id', $m->user_id)->value('mobile') ?? '';
        }

        $address = $m->address ?? null;
        if (empty($address) && $m instanceof Member && $m->relationLoaded('user') && $m->user) {
            $address = $m->user->address;
        } elseif (empty($address) && $m instanceof Member && $m->user_id) {
            $address = User::where('id', $m->user_id)->value('address') ?? '';
        }

        return [
            'id' => $m->id,
            'userId' => $m->user_id,
            'parentMemberId' => $m->parent_member_id,
            'firstName' => $m->first_name,
            'lastName' => $m->last_name,
            'dob' => $m->dob,
            'email' => $m->email,
            'mobile' => $mobile ?? '',
            'address' => $address ?? '',
            'sex' => $m->sex,
            'memberType' => $m->member_type,
            'membership' => (bool)$m->membership,
            'trainingEligible' => (bool)$m->training_eligible,
            'playEligible' => (bool)$m->play_eligible,
            'grade' => $m->grade,
            'biMemberId' => $m->bi_member_id ?? "",
            'nickname' => $m->nickname ?? "",
            'status' => $m->status,
            'credit' => (float)$m->credit,
            'skipCreditConsumption' => (bool)($m->skip_credit_consumption ?? false),
            'applyDiscount' => (bool)($m->apply_discount ?? false),
        ];
    }

    private function resolveTrainingEligible(Request $request): bool
    {
        if ($request->has('trainingEligible')) {
            return $request->boolean('trainingEligible');
        }

        return $request->memberType === 'junior';
    }

    private function resolvePlayEligible(Request $request): bool
    {
        if ($request->has('playEligible')) {
            return $request->boolean('playEligible');
        }

        return false;
    }

    public function bulkUpload(Request $request)
    {
        if ($response = PermissionHelper::requireAdminPermission($request, 'members.create')) {
            return $response;
        }

        $request->validate([
            'file' => 'required|file|mimes:csv,txt',
        ]);

        $file = $request->file('file');
        $filePath = $file->getRealPath();

        $rows = [];
        if (($handle = fopen($filePath, 'r')) !== false) {
            $header = null;
            while (($row = fgetcsv($handle, 1000, ',')) !== false) {
                if (!$header) {
                    $header = array_map(fn($h) => strtolower(trim(str_replace(['"', "'"], '', $h))), $row);
                } else {
                    $rows[] = array_combine($header, $row);
                }
            }
            fclose($handle);
        }

        $createdCount = 0;
        $allowExamples = filter_var($request->input('allow_examples', false), FILTER_VALIDATE_BOOLEAN);

        DB::transaction(function () use ($rows, &$createdCount, $allowExamples) {
            $validRows = [];
            foreach ($rows as $row) {
                $firstName = trim((string) ($row['first_name'] ?? $row['firstname'] ?? ''));
                $email = trim((string) ($row['email'] ?? ''));

                if ($firstName === '' || $email === '') {
                    continue;
                }
                if (preg_match('/^(REFERENCE_DO_NOT_IMPORT|AVAILABLE_|NOTES)/i', $firstName)) {
                    continue;
                }
                if (!$allowExamples && str_ends_with(strtolower($email), '@example.com')) {
                    continue;
                }
                $validRows[] = $row;
            }

            $adultRows = [];
            $juniorRows = [];
            foreach ($validRows as $row) {
                $memberType = strtolower(trim((string) ($row['member_type'] ?? $row['membertype'] ?? 'adult')));
                if ($memberType === 'junior') {
                    $juniorRows[] = $row;
                } else {
                    $adultRows[] = $row;
                }
            }

            // PASS 1: Adults
            foreach ($adultRows as $row) {
                $firstName = trim((string) ($row['first_name'] ?? $row['firstname'] ?? ''));
                $lastName = trim((string) ($row['last_name'] ?? $row['lastname'] ?? ''));
                $email = trim((string) ($row['email'] ?? ''));

                $user = User::where('email', $email)->first();
                if (!$user) {
                    $user = User::create([
                        'id' => 'u_' . Str::random(8),
                        'first_name' => $firstName,
                        'last_name' => $lastName,
                        'email' => $email,
                        'sex' => $row['sex'] ?? 'male',
                        'dob' => $row['dob'] ?? '1990-01-01',
                        'mobile' => $row['mobile'] ?? $row['phone'] ?? '',
                        'address' => $row['address'] ?? '',
                        'password' => Hash::make(Str::password(16)),
                        'role' => 'member',
                        'status' => 'active',
                    ]);
                } else {
                    $userUpdates = [];
                    if (!empty($firstName) && $user->first_name !== $firstName) $userUpdates['first_name'] = $firstName;
                    if (!empty($lastName) && $user->last_name !== $lastName) $userUpdates['last_name'] = $lastName;
                    if (!empty($row['dob']) && $user->dob !== $row['dob']) $userUpdates['dob'] = $row['dob'];
                    if (!empty($row['sex']) && $user->sex !== $row['sex']) $userUpdates['sex'] = $row['sex'];
                    if (!empty($userUpdates)) {
                        $user->update($userUpdates);
                    }
                }

                $member = Member::where('email', $email)->first();
                if (!$member) {
                    Member::create([
                        'id' => 'm_' . Str::random(8),
                        'user_id' => $user->id,
                        'parent_member_id' => null,
                        'first_name' => $firstName,
                        'last_name' => $lastName,
                        'dob' => $row['dob'] ?? '1990-01-01',
                        'email' => $email,
                        'mobile' => $row['mobile'] ?? $row['phone'] ?? $user->mobile ?? '',
                        'sex' => $row['sex'] ?? 'male',
                        'member_type' => 'adult',
                        'membership' => filter_var($row['membership'] ?? true, FILTER_VALIDATE_BOOLEAN),
                        'training_eligible' => filter_var($row['training_eligible'] ?? $row['trainingeligible'] ?? false, FILTER_VALIDATE_BOOLEAN),
                        'play_eligible' => filter_var($row['play_eligible'] ?? $row['playeligible'] ?? false, FILTER_VALIDATE_BOOLEAN),
                        'grade' => $row['grade'] ?? 'B',
                        'bi_member_id' => $row['bi_member_id'] ?? $row['bimemberid'] ?? null,
                        'nickname' => $row['nickname'] ?? $row['alias'] ?? null,
                        'status' => $row['status'] ?? 'active',
                        'credit' => 0.00,
                    ]);
                    $createdCount++;
                } else {
                    $memberUpdates = [];
                    if (!$member->user_id) $memberUpdates['user_id'] = $user->id;
                    if ($member->member_type !== 'adult') $memberUpdates['member_type'] = 'adult';
                    if (!empty($firstName) && $member->first_name !== $firstName) $memberUpdates['first_name'] = $firstName;
                    if (!empty($lastName) && $member->last_name !== $lastName) $memberUpdates['last_name'] = $lastName;
                    if (!empty($memberUpdates)) {
                        $member->update($memberUpdates);
                    }
                }
            }

            // PASS 2: Juniors
            foreach ($juniorRows as $row) {
                $firstName = trim((string) ($row['first_name'] ?? $row['firstname'] ?? ''));
                $lastName = trim((string) ($row['last_name'] ?? $row['lastname'] ?? ''));
                $email = trim((string) ($row['email'] ?? ''));
                $parentBi = trim((string) ($row['parent_bi_member_id'] ?? $row['parent_bi'] ?? ''));
                $parentEmail = trim((string) ($row['parent_email'] ?? ''));

                $parent = null;
                if ($parentBi !== '') {
                    $parent = Member::where('bi_member_id', $parentBi)
                        ->where('member_type', 'adult')
                        ->first();
                }
                if (!$parent && $parentEmail !== '') {
                    $parent = Member::where('email', $parentEmail)
                        ->where('member_type', 'adult')
                        ->first();
                }

                $user = null;
                if ($parent && $parent->user_id) {
                    $user = User::find($parent->user_id);
                }
                if (!$user && $email !== '') {
                    $user = User::where('email', $email)->first();
                }
                if (!$user) {
                    $user = User::create([
                        'id' => 'u_' . Str::random(8),
                        'first_name' => $firstName,
                        'last_name' => $lastName,
                        'email' => $email,
                        'sex' => $row['sex'] ?? 'male',
                        'dob' => $row['dob'] ?? '1990-01-01',
                        'mobile' => $row['mobile'] ?? $row['phone'] ?? '',
                        'address' => $row['address'] ?? '',
                        'password' => Hash::make(Str::password(16)),
                        'role' => 'member',
                        'status' => 'active',
                    ]);
                }

                $member = Member::where('email', $email)
                    ->where('first_name', $firstName)
                    ->where('last_name', $lastName)
                    ->first();
                if (!$member && $email !== '') {
                    $member = Member::where('email', $email)->where('member_type', 'junior')->first();
                }

                if (!$member) {
                    Member::create([
                        'id' => 'm_' . Str::random(8),
                        'user_id' => $user->id,
                        'parent_member_id' => $parent?->id,
                        'first_name' => $firstName,
                        'last_name' => $lastName,
                        'dob' => $row['dob'] ?? '1990-01-01',
                        'email' => $email,
                        'mobile' => $row['mobile'] ?? $row['phone'] ?? $parent?->mobile ?? '',
                        'sex' => $row['sex'] ?? 'male',
                        'member_type' => 'junior',
                        'membership' => filter_var($row['membership'] ?? false, FILTER_VALIDATE_BOOLEAN),
                        'training_eligible' => filter_var($row['training_eligible'] ?? $row['trainingeligible'] ?? true, FILTER_VALIDATE_BOOLEAN),
                        'play_eligible' => filter_var($row['play_eligible'] ?? $row['playeligible'] ?? false, FILTER_VALIDATE_BOOLEAN),
                        'grade' => $row['grade'] ?? 'Beginner',
                        'bi_member_id' => $row['bi_member_id'] ?? $row['bimemberid'] ?? null,
                        'nickname' => $row['nickname'] ?? $row['alias'] ?? null,
                        'status' => $row['status'] ?? 'active',
                        'credit' => 0.00,
                    ]);
                    $createdCount++;
                }
            }
        });

        return response()->json([
            'message' => "Successfully uploaded and created {$createdCount} members.",
            'createdCount' => $createdCount
        ]);
    }
}
