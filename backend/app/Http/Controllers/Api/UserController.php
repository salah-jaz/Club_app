<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AdminRole;
use App\Models\Grade;
use App\Models\Member;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use App\Helpers\MailHelper;
use App\Helpers\PermissionHelper;
use Illuminate\Support\Facades\DB;

class UserController extends Controller
{
    public function index(Request $request)
    {
        // Admins only: needs approvals.view or members.view.
        if ($response = PermissionHelper::authorizeAdmin($request)) {
            return $response;
        }

        $caller = $request->user();
        if (!PermissionHelper::userHasPermission($caller, 'approvals.view')
            && !PermissionHelper::userHasPermission($caller, 'members.view')) {
            return response()->json(['message' => 'You do not have permission to perform this action.'], 403);
        }

        $query = User::query();

        if ($request->has('status')) {
            $query->where('status', $request->status);
        }

        $users = $query->orderBy('created_at', 'desc')->get();

        return response()->json($users->map(fn($u) => $this->formatUser($u)));
    }

    public function approve(Request $request, $id)
    {
        if ($response = PermissionHelper::requireAdminPermission($request, 'approvals.edit')) {
            return $response;
        }

        $request->validate([
            'memberType' => 'sometimes|in:adult,junior',
            'grade' => [
                'sometimes',
                'string',
                \Illuminate\Validation\Rule::exists('grades', 'name')->where(function ($query) use ($request) {
                    $query->where('type', $request->input('memberType', 'adult'));
                })
            ],
            'membership' => 'sometimes|boolean',
            'trainingEligible' => 'sometimes|boolean',
            'playEligible' => 'sometimes|boolean',
            'skipCreditConsumption' => 'sometimes|boolean',
            'applyDiscount' => 'sometimes|boolean',
        ]);

        return DB::transaction(function () use ($request, $id) {
            $user = User::where('id', $id)->lockForUpdate()->firstOrFail();

            $existingMember = Member::where('user_id', $user->id)
                ->where(function ($q) {
                    $q->where('member_type', '!=', 'junior')
                      ->orWhere('status', '!=', 'pending');
                })
                ->first();

            if ($user->status !== 'created' || $existingMember) {
                return response()->json([
                    'message' => 'User is already approved or not pending approval.',
                    'user' => $this->formatUser($user),
                    'member' => $existingMember ? $this->formatMember($existingMember) : null,
                ], 422);
            }

            $memberType = $request->input('memberType', 'adult');

            // Before creating a member, check for an existing active member with the same email
            $existingActive = Member::where('email', $user->email)
                ->where('status', 'active')
                ->exists();
            if ($existingActive) {
                return response()->json([
                    'message' => 'An active member with this email already exists.',
                ], 422);
            }

            $user->status = 'active';
            $user->save();

            $membership = $request->has('membership')
                ? $request->boolean('membership')
                : true;
            $trainingEligible = $request->has('trainingEligible')
                ? $request->boolean('trainingEligible')
                : ($memberType === 'junior');
            $playEligible = $request->has('playEligible')
                ? $request->boolean('playEligible')
                : false;
            $skipCreditConsumption = $request->has('skipCreditConsumption')
                ? $request->boolean('skipCreditConsumption')
                : false;
            $applyDiscount = $request->has('applyDiscount')
                ? $request->boolean('applyDiscount')
                : false;

            $defaultGrade = Grade::where('type', $memberType)->first()?->name ?? ($memberType === 'junior' ? 'Beginner' : 'B');

            try {
                $member = Member::create([
                    'id' => 'm_' . Str::random(8),
                    'user_id' => $user->id,
                    'first_name' => $user->first_name,
                    'last_name' => $user->last_name,
                    'dob' => $user->dob,
                    'email' => $user->email,
                    'mobile' => $user->mobile,
                    'sex' => $user->sex,
                    'member_type' => $memberType,
                    'membership' => $membership,
                    'training_eligible' => $trainingEligible,
                    'play_eligible' => $playEligible,
                    'skip_credit_consumption' => $skipCreditConsumption,
                    'apply_discount' => $applyDiscount,
                    'grade' => $request->input('grade', $defaultGrade),
                    'nickname' => $user->nickname,
                    'status' => 'active',
                    'credit' => 0.00,
                ]);
            } catch (\Illuminate\Database\QueryException $e) {
                return response()->json([
                    'message' => 'An active member with this email or user already exists.',
                ], 422);
            }

            // Automatically link any pending junior submitted with this adult's registration.
            if ($member->member_type === 'adult') {
                Member::where('user_id', $user->id)
                    ->where('member_type', 'junior')
                    ->where('status', 'pending')
                    ->whereNull('parent_member_id')
                    ->update([
                        'parent_member_id' => $member->id,
                        'email' => $member->email,
                    ]);
            }

            try {
                MailHelper::sendApprovalEmail($user);
            } catch (\Exception $e) {
                logger()->error("Approval email failed: " . $e->getMessage());
            }

            return response()->json([
                'message' => 'User approved successfully.',
                'user' => $this->formatUser($user),
                'member' => $this->formatMember($member),
            ]);
        });
    }

    public function reject($id)
    {
        if ($response = PermissionHelper::requireAdminPermission(request(), 'approvals.delete')) {
            return $response;
        }

        $user = User::findOrFail($id);
        $user->status = 'rejected';
        $user->save();
        $user->tokens()->delete();

        try {
            MailHelper::sendRejectionEmail($user);
        } catch (\Exception $e) {
            logger()->error("Rejection email failed: " . $e->getMessage());
        }

        return response()->json([
            'message' => 'User rejected successfully.',
            'user' => $this->formatUser($user)
        ]);
    }

    public function setRole(Request $request, $id)
    {
        if ($response = PermissionHelper::requireAdminPermission($request, 'admin_management.edit')) {
            return $response;
        }

        $request->validate([
            'role' => 'required|in:admin,member,volunteer',
            'adminRoleId' => 'required_if:role,admin|nullable|string|exists:admin_roles,id',
        ]);

        $caller = $request->user();
        $user = User::findOrFail($id);
        $wasAdmin = $user->role === 'admin';

        if ($request->role === 'admin') {
            $adminRole = AdminRole::findOrFail($request->adminRoleId);

            if ($adminRole->is_super && !$caller->is_super_admin) {
                return response()->json(['message' => 'Only super admins can assign the Super Admin role.'], 403);
            }

            if ($user->is_super_admin && !$caller->is_super_admin) {
                return response()->json(['message' => 'Only super admins can modify super admin accounts.'], 403);
            }

            // Changing a super admin to a non-super role must leave at least one super admin.
            if ($user->is_super_admin && !$adminRole->is_super && $this->remainingSuperAdminCount($user) < 1) {
                return response()->json(['message' => 'At least one super admin must remain.'], 422);
            }

            $user->role = 'admin';
            $user->admin_role_id = $adminRole->id;
            $user->is_super_admin = (bool) $adminRole->is_super;
        } else {
            if ($wasAdmin && $user->is_super_admin) {
                if (!$caller->is_super_admin) {
                    return response()->json(['message' => 'Only super admins can modify super admin accounts.'], 403);
                }

                if ($this->remainingSuperAdminCount($user) < 1) {
                    return response()->json(['message' => 'At least one super admin must remain.'], 422);
                }
            }

            $user->role = $request->role;
            $user->admin_role_id = null;
            $user->is_super_admin = false;
        }

        $user->save();

        return response()->json([
            'message' => 'User role updated successfully.',
            'user' => $this->formatUser($user)
        ]);
    }

    private function remainingSuperAdminCount(User $excluding): int
    {
        return User::where('role', 'admin')
            ->where('is_super_admin', true)
            ->where('id', '!=', $excluding->id)
            ->count();
    }

    private function formatUser(User|\stdClass $u)
    {
        $firstName = $u->first_name;
        $lastName = $u->last_name;
        $nickname = $u->nickname;
        $sex = $u->sex;
        $dob = $u->dob;
        $mobile = $u->mobile;

        if ($u instanceof User && $u->status !== 'created') {
            $member = Member::where('user_id', $u->id)
                ->orderByRaw("CASE WHEN member_type = 'adult' THEN 0 WHEN parent_member_id IS NULL THEN 1 ELSE 2 END")
                ->orderBy('created_at')
                ->first();

            if ($member && ($member->member_type === 'adult' || is_null($member->parent_member_id))) {
                $firstName = $member->first_name ?: $u->first_name;
                $lastName = $member->last_name ?: $u->last_name;
                $nickname = $member->nickname ?? $u->nickname;
                $sex = $member->sex ?? $u->sex;
                $dob = $member->dob ?? $u->dob;
                $mobile = $member->mobile ?? $u->mobile;

                if (($u->first_name !== $firstName || $u->last_name !== $lastName) && !empty($firstName)) {
                    $u->first_name = $firstName;
                    $u->last_name = $lastName;
                    $u->save();
                }
            }
        }

        return [
             'id' => $u->id,
             'firstName' => $firstName,
             'lastName' => $lastName,
             'nickname' => $nickname,
             'sex' => $sex,
            'dob' => $dob,
            'email' => $u->email,
            'mobile' => $mobile,
            'address' => $u->address,
            'role' => $u->role,
            'status' => $u->status,
            'createdAt' => $u->created_at instanceof \Carbon\CarbonInterface
                ? $u->created_at->toISOString()
                : ($u->created_at instanceof \DateTimeInterface ? $u->created_at->format(\DateTimeInterface::ATOM) : (string) $u->created_at),
        ];
    }

    private function formatMember(Member|\stdClass $m)
    {
        $mobile = $m->mobile ?? null;
        if (empty($mobile) && $m instanceof Member && $m->user_id) {
            $mobile = User::where('id', $m->user_id)->value('mobile') ?? '';
        }

        return [
            'id' => $m->id,
            'userId' => $m->user_id,
            'firstName' => $m->first_name,
            'lastName' => $m->last_name,
            'dob' => $m->dob,
            'email' => $m->email,
            'mobile' => $mobile ?? '',
            'sex' => $m->sex,
            'memberType' => $m->member_type,
            'membership' => (bool) $m->membership,
            'trainingEligible' => (bool) $m->training_eligible,
            'playEligible' => (bool) $m->play_eligible,
            'grade' => $m->grade,
            'biMemberId' => $m->bi_member_id ?? '',
            'nickname' => $m->nickname ?? '',
            'status' => $m->status,
            'credit' => (float) $m->credit,
            'skipCreditConsumption' => (bool) ($m->skip_credit_consumption ?? false),
            'applyDiscount' => (bool) ($m->apply_discount ?? false),
        ];
    }
}
