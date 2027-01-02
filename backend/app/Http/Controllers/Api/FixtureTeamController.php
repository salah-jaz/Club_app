<?php

namespace App\Http\Controllers\Api;

use App\Helpers\PermissionHelper;
use App\Http\Controllers\Controller;
use App\Models\FixtureTeam;
use App\Models\Member;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class FixtureTeamController extends Controller
{
    private function getMemberGroupIds($user): array
    {
        if (!$user) {
            return [];
        }

        $memberIds = Member::where('user_id', $user->id)
            ->orWhereIn('parent_member_id', function ($query) use ($user) {
                $query->select('id')->from('members')->where('user_id', $user->id);
            })
            ->pluck('id')
            ->all();

        if (empty($memberIds)) {
            return [];
        }

        return DB::table('league_group_member')
            ->whereIn('member_id', $memberIds)
            ->pluck('league_group_id')
            ->unique()
            ->values()
            ->all();
    }

    public function index(Request $request)
    {
        $user = $request->user();
        if (!$user) {
            return response()->json(['message' => 'Unauthenticated.'], 401);
        }

        if ($user->role === 'admin') {
            if ($response = PermissionHelper::requireAdminPermission($request, 'fixtures.view')) {
                return $response;
            }
        } else {
            if (empty($this->getMemberGroupIds($user))) {
                return response()->json([
                    'message' => 'Access denied. You must belong to at least one group to access Fixtures.',
                ], 403);
            }
        }

        $teams = FixtureTeam::with('leagueGroup')
            ->orderByDesc('created_at')
            ->get();

        return response()->json($teams->map(fn ($t) => $this->formatTeam($t)));
    }

    public function store(Request $request)
    {
        $user = $request->user();
        if (!$user) {
            return response()->json(['message' => 'Unauthenticated.'], 401);
        }

        $targetGroupId = $request->input('leagueGroupId') ?? $request->input('league_group_id');

        if ($user->role === 'admin') {
            if ($response = PermissionHelper::requireAdminPermission($request, 'fixtures.create')) {
                return $response;
            }
        } else {
            $groupIds = $this->getMemberGroupIds($user);
            if (empty($groupIds)) {
                return response()->json([
                    'message' => 'Access denied. You must belong to at least one group to access Fixtures.',
                ], 403);
            }
            if ($targetGroupId && !in_array($targetGroupId, $groupIds, true)) {
                return response()->json([
                    'message' => 'You can only create team configs for groups you belong to.',
                ], 403);
            }
        }

        $request->validate([
            'year' => 'required|string|max:20',
            'grade' => 'required|string|max:255',
            'section' => 'required|string|max:255',
            'leagueGroupId' => 'sometimes|required_without:league_group_id|string|exists:league_groups,id',
            'league_group_id' => 'sometimes|required_without:leagueGroupId|string|exists:league_groups,id',
            'home' => 'required|string|max:255',
            'away' => 'required|string|max:5000',
        ]);

        $team = FixtureTeam::create([
            'id' => 'ftm_' . Str::random(8),
            'year' => trim($request->input('year')),
            'grade' => trim($request->input('grade')),
            'section' => trim($request->input('section')),
            'league_group_id' => $targetGroupId,
            'home' => trim($request->input('home')),
            'away' => trim($request->input('away')),
            'status' => 'active',
        ]);

        return response()->json($this->formatTeam($team->load('leagueGroup')), 201);
    }

    public function update(Request $request, $id)
    {
        $user = $request->user();
        if (!$user) {
            return response()->json(['message' => 'Unauthenticated.'], 401);
        }

        $team = FixtureTeam::findOrFail($id);
        $targetGroupId = $request->input('leagueGroupId') ?? $request->input('league_group_id');

        if ($user->role === 'admin') {
            if ($response = PermissionHelper::requireAdminPermission($request, 'fixtures.edit')) {
                return $response;
            }
        } else {
            $groupIds = $this->getMemberGroupIds($user);
            if (empty($groupIds)) {
                return response()->json([
                    'message' => 'Access denied. You must belong to at least one group to access Fixtures.',
                ], 403);
            }
            if (!in_array($team->league_group_id, $groupIds, true)) {
                return response()->json([
                    'message' => 'Unauthorized. You can only edit team configs associated with your groups.',
                ], 403);
            }
            if ($targetGroupId && !in_array($targetGroupId, $groupIds, true)) {
                return response()->json([
                    'message' => 'You can only assign team configs to groups you belong to.',
                ], 403);
            }
        }

        $request->validate([
            'year' => 'sometimes|required|string|max:20',
            'grade' => 'sometimes|required|string|max:255',
            'section' => 'sometimes|required|string|max:255',
            'leagueGroupId' => 'sometimes|required|string|exists:league_groups,id',
            'league_group_id' => 'sometimes|required|string|exists:league_groups,id',
            'home' => 'sometimes|required|string|max:255',
            'away' => 'sometimes|required|string|max:5000',
            'status' => 'sometimes|required|string|in:active,closed',
        ]);

        $updates = [];
        if ($request->has('year')) {
            $updates['year'] = trim($request->input('year'));
        }
        if ($request->has('grade')) {
            $updates['grade'] = trim($request->input('grade'));
        }
        if ($request->has('section')) {
            $updates['section'] = trim($request->input('section'));
        }
        if ($targetGroupId !== null) {
            $updates['league_group_id'] = $targetGroupId;
        }
        if ($request->has('home')) {
            $updates['home'] = trim($request->input('home'));
        }
        if ($request->has('away')) {
            $updates['away'] = trim($request->input('away'));
        }
        if ($request->has('status')) {
            $updates['status'] = strtolower(trim((string) $request->input('status')));
        }

        $team->update($updates);

        return response()->json($this->formatTeam($team->fresh()->load('leagueGroup')));
    }

    public function destroy(Request $request, $id)
    {
        $user = $request->user();
        if (!$user) {
            return response()->json(['message' => 'Unauthenticated.'], 401);
        }

        if ($user->role !== 'admin') {
            return response()->json([
                'message' => 'Members are not authorized to delete team configs.',
            ], 403);
        }

        if ($response = PermissionHelper::requireAdminPermission($request, 'fixtures.delete')) {
            return $response;
        }

        $team = FixtureTeam::findOrFail($id);
        $team->delete();

        return response()->json(['message' => 'Team config deleted successfully.']);
    }

    private function formatTeam(FixtureTeam $t): array
    {
        return [
            'id' => $t->id,
            'year' => $t->year,
            'grade' => $t->grade,
            'section' => $t->section,
            'leagueGroupId' => $t->league_group_id,
            'league_group_id' => $t->league_group_id,
            'leagueGroupName' => $t->leagueGroup?->name,
            'leagueGroupType' => $t->leagueGroup?->group_type,
            'home' => $t->home,
            'away' => $t->away,
            'status' => $t->status ?: 'active',
            'isClosed' => ($t->status === 'closed'),
            'createdAt' => optional($t->created_at)?->toISOString(),
            'updatedAt' => optional($t->updated_at)?->toISOString(),
        ];
    }
}
