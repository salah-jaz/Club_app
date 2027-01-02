<?php

namespace App\Http\Controllers\Api;

use App\Helpers\PermissionHelper;
use App\Http\Controllers\Controller;
use App\Models\FixtureAwayTeam;
use App\Models\FixtureTeam;
use App\Models\Member;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class FixtureAwayTeamController extends Controller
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
            if ($response = PermissionHelper::requireAnyAdminPermission($request, [
                'fixtures.view',
                'fixtures.create',
                'fixtures.edit',
            ])) {
                return $response;
            }
        } else {
            if (empty($this->getMemberGroupIds($user))) {
                return response()->json([
                    'message' => 'Access denied. You must belong to at least one group to access Fixtures.',
                ], 403);
            }
        }

        $awayTeams = FixtureAwayTeam::orderBy('name')->get(['id', 'name']);

        return response()->json($awayTeams);
    }

    public function store(Request $request)
    {
        $user = $request->user();
        if (!$user) {
            return response()->json(['message' => 'Unauthenticated.'], 401);
        }

        if ($user->role === 'admin') {
            if ($response = PermissionHelper::requireAnyAdminPermission($request, [
                'fixtures.create',
                'fixtures.edit',
            ])) {
                return $response;
            }
        } else {
            if (empty($this->getMemberGroupIds($user))) {
                return response()->json([
                    'message' => 'Access denied. You must belong to at least one group to access Fixtures.',
                ], 403);
            }
        }

        $rawName = $request->input('name');
        $name = is_string($rawName) ? trim($rawName) : '';

        if ($name === '') {
            return response()->json([
                'message' => 'Away team name is required.',
                'errors' => ['name' => ['Away team name is required.']],
            ], 422);
        }

        if (mb_strlen($name) > 120) {
            return response()->json([
                'message' => 'Away team name must not exceed 120 characters.',
                'errors' => ['name' => ['Away team name must not exceed 120 characters.']],
            ], 422);
        }

        $exists = FixtureAwayTeam::whereRaw('LOWER(name) = ?', [mb_strtolower($name)])->exists();
        if ($exists) {
            return response()->json([
                'message' => 'Away team already exists.',
                'errors' => ['name' => ['Away team already exists.']],
            ], 422);
        }

        $awayTeam = FixtureAwayTeam::create(['name' => $name]);

        return response()->json([
            'id' => $awayTeam->id,
            'name' => $awayTeam->name,
        ], 201);
    }

    public function update(Request $request, $id)
    {
        $user = $request->user();
        if (!$user) {
            return response()->json(['message' => 'Unauthenticated.'], 401);
        }

        if ($user->role === 'admin') {
            if ($response = PermissionHelper::requireAnyAdminPermission($request, [
                'fixtures.create',
                'fixtures.edit',
            ])) {
                return $response;
            }
        } else {
            if (empty($this->getMemberGroupIds($user))) {
                return response()->json([
                    'message' => 'Access denied. You must belong to at least one group to access Fixtures.',
                ], 403);
            }
        }

        $awayTeam = FixtureAwayTeam::find($id);
        if (!$awayTeam) {
            return response()->json(['message' => 'Away team not found.'], 404);
        }

        $rawName = $request->input('name');
        $name = is_string($rawName) ? trim($rawName) : '';

        if ($name === '') {
            return response()->json([
                'message' => 'Away team name is required.',
                'errors' => ['name' => ['Away team name is required.']],
            ], 422);
        }

        if (mb_strlen($name) > 120) {
            return response()->json([
                'message' => 'Away team name must not exceed 120 characters.',
                'errors' => ['name' => ['Away team name must not exceed 120 characters.']],
            ], 422);
        }

        if (str_contains($name, ',')) {
            return response()->json([
                'message' => 'Away team name must not contain commas.',
                'errors' => ['name' => ['Away team name must not contain commas.']],
            ], 422);
        }

        $exists = FixtureAwayTeam::where('id', '!=', $awayTeam->id)
            ->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])
            ->exists();
        if ($exists) {
            return response()->json([
                'message' => 'Away team already exists.',
                'errors' => ['name' => ['Away team already exists.']],
            ], 422);
        }

        $oldName = $awayTeam->name;
        $oldLower = mb_strtolower(trim($oldName));

        DB::transaction(function () use ($awayTeam, $name, $oldName, $oldLower) {
            $awayTeam->update(['name' => $name]);

            if ($oldName !== $name) {
                $configs = FixtureTeam::whereNotNull('away')->get();
                foreach ($configs as $config) {
                    $parts = array_values(array_filter(
                        array_map('trim', explode(',', (string) $config->away)),
                        fn ($part) => $part !== ''
                    ));

                    $changed = false;
                    $updatedParts = [];
                    foreach ($parts as $part) {
                        if (mb_strtolower($part) === $oldLower) {
                            $candidate = $name;
                            if ($part !== $name) {
                                $changed = true;
                            }
                        } else {
                            $candidate = $part;
                        }

                        $existsInUpdated = false;
                        foreach ($updatedParts as $existing) {
                            if (mb_strtolower($existing) === mb_strtolower($candidate)) {
                                $existsInUpdated = true;
                                break;
                            }
                        }
                        if (!$existsInUpdated) {
                            $updatedParts[] = $candidate;
                        } elseif (mb_strtolower($part) === $oldLower) {
                            $changed = true;
                        }
                    }

                    if ($changed) {
                        $config->update(['away' => implode(', ', $updatedParts)]);
                    }
                }
            }
        });

        return response()->json([
            'id' => $awayTeam->id,
            'name' => $awayTeam->name,
            'oldName' => $oldName,
        ]);
    }

    public function destroy(Request $request, $id)
    {
        $user = $request->user();
        if (!$user) {
            return response()->json(['message' => 'Unauthenticated.'], 401);
        }

        if ($user->role !== 'admin') {
            return response()->json([
                'message' => 'Members are not authorized to delete away teams.',
            ], 403);
        }

        if ($response = PermissionHelper::requireAnyAdminPermission($request, [
            'fixtures.create',
            'fixtures.edit',
            'fixtures.delete',
        ])) {
            return $response;
        }

        $awayTeam = FixtureAwayTeam::find($id);
        if (!$awayTeam) {
            return response()->json(['message' => 'Away team not found.'], 404);
        }

        $awayTeam->delete();

        return response()->json(['message' => 'Away team deleted successfully.']);
    }
}
