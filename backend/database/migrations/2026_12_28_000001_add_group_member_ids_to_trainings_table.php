<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('trainings', function (Blueprint $table) {
            $table->json('group_member_ids')->nullable()->after('league_group_ids');
        });

        // Backfill existing group trainings with the union of their current group
        // members and any members who already have invitations or attendance rows
        // in the same series-month, so already-removed members stay preserved.
        $groupTrainings = DB::table('trainings')
            ->where('is_group_training', true)
            ->get();

        foreach ($groupTrainings as $tr) {
            $groupIds = is_string($tr->league_group_ids)
                ? (json_decode($tr->league_group_ids, true) ?? [])
                : (is_array($tr->league_group_ids) ? $tr->league_group_ids : []);

            $memberIds = [];
            if (!empty($groupIds)) {
                $rawGroupMemberIds = DB::table('league_group_member')
                    ->whereIn('league_group_id', $groupIds)
                    ->pluck('member_id')
                    ->unique()
                    ->values()
                    ->all();

                if (!empty($rawGroupMemberIds)) {
                    $targetType = strtolower($tr->target_type ?? 'junior');
                    $memberIds = DB::table('members')
                        ->whereIn('id', $rawGroupMemberIds)
                        ->whereRaw('LOWER(member_type) = ?', [$targetType])
                        ->where('status', 'active')
                        ->pluck('id')
                        ->all();
                }
            }

            $parentId = $tr->parent_id ?: $tr->id;
            $month = $tr->start_date ? substr((string) $tr->start_date, 0, 7) : null;

            $monthSessionIds = DB::table('trainings')
                ->where(function ($q) use ($parentId) {
                    $q->where('parent_id', $parentId)->orWhere('id', $parentId);
                })
                ->get(['id', 'start_date'])
                ->filter(fn ($s) => $month === null || ($s->start_date && substr((string) $s->start_date, 0, 7) === $month))
                ->pluck('id')
                ->all();

            if (!empty($monthSessionIds)) {
                $invMemberIds = DB::table('training_invitations')
                    ->whereIn('training_id', $monthSessionIds)
                    ->pluck('member_id')
                    ->all();
                $dateMemberIds = DB::table('training_dates')
                    ->whereIn('training_id', $monthSessionIds)
                    ->pluck('member_id')
                    ->all();
                $memberIds = array_merge($memberIds, $invMemberIds, $dateMemberIds);
            }

            $snapshot = array_values(array_unique(array_filter($memberIds, fn ($id) => is_string($id) && $id !== '')));

            DB::table('trainings')
                ->where('id', $tr->id)
                ->update(['group_member_ids' => json_encode($snapshot)]);
        }
    }

    public function down(): void
    {
        Schema::table('trainings', function (Blueprint $table) {
            $table->dropColumn('group_member_ids');
        });
    }
};
