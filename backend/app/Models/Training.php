<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

/**
 * @property string $id
 * @property string|null $parent_id
 * @property string $name
 * @property string $start_date
 * @property string $end_date
 * @property int $repeat_weeks
 * @property int $repeat_months
 * @property int $sessions
 * @property int $slots
 * @property int|null $duration
 * @property float $fees
 * @property string|null $coach
 * @property string|null $location
 * @property string $status
 * @property string|null $cancel_reason
 * @property string|null $target_type
 * @property bool $is_group_training
 * @property array|null $league_group_ids
 * @property array|null $group_member_ids
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 */
class Training extends Model
{
    public $incrementing = false;
    protected $keyType = 'string';

    protected $fillable = [
        'id',
        'parent_id',
        'name',
        'start_date',
        'end_date',
        'repeat_weeks',
        'repeat_months',
        'sessions',
        'slots',
        'duration',
        'fees',
        'coach',
        'location',
        'status',
        'cancel_reason',
        'target_type',
        'is_group_training',
        'league_group_ids',
        'group_member_ids',
    ];

    protected $casts = [
        'repeat_weeks' => 'integer',
        'repeat_months' => 'integer',
        'sessions' => 'integer',
        'slots' => 'integer',
        'fees' => 'float',
        'is_group_training' => 'boolean',
        'league_group_ids' => 'array',
        'group_member_ids' => 'array',
    ];

    public function trainingInvitations(): HasMany
    {
        return $this->hasMany(TrainingInvitation::class);
    }

    public function trainingDates(): HasMany
    {
        return $this->hasMany(TrainingDate::class);
    }

    public function trainingUpdateRequests(): HasMany
    {
        return $this->hasMany(TrainingUpdateRequest::class);
    }

    /**
     * Resolve unique active member IDs belonging to the given league groups.
     */
    public static function resolveActiveMemberIdsForGroups(array $groupIds, string $targetType): array
    {
        $cleanGroupIds = array_values(array_unique(array_filter(
            $groupIds,
            fn ($id) => is_string($id) && $id !== ''
        )));

        if (empty($cleanGroupIds)) {
            return [];
        }

        $memberIds = DB::table('league_group_member')
            ->whereIn('league_group_id', $cleanGroupIds)
            ->pluck('member_id')
            ->unique()
            ->values()
            ->all();

        if (empty($memberIds)) {
            return [];
        }

        return Member::where('member_type', strtolower($targetType))
            ->where('status', 'active')
            ->whereIn('id', $memberIds)
            ->pluck('id')
            ->unique()
            ->values()
            ->all();
    }

    /**
     * Effective group roster for this training program.
     *
     * Uses the creation-time snapshot (group_member_ids) so subsequent edits to
     * the group never add or remove members from already-created trainings.
     * Falls back to live group members unioned with existing invitations/dates
     * only for legacy rows where group_member_ids is still null.
     */
    public function effectiveGroupMemberIds(): ?array
    {
        if (!$this->is_group_training) {
            return null;
        }

        if (is_array($this->group_member_ids)) {
            return array_values(array_unique(array_filter(
                $this->group_member_ids,
                fn ($id) => is_string($id) && $id !== ''
            )));
        }

        $groupIds = is_array($this->league_group_ids)
            ? $this->league_group_ids
            : (is_string($this->league_group_ids) ? (json_decode($this->league_group_ids, true) ?? []) : []);

        $ids = self::resolveActiveMemberIdsForGroups($groupIds, $this->target_type ?? 'junior');

        $parentId = $this->parent_id ?: $this->id;
        $month = $this->start_date ? \Carbon\Carbon::parse($this->start_date)->format('Y-m') : null;
        $monthSessionIds = self::where('parent_id', $parentId)
            ->orWhere('id', $parentId)
            ->get(['id', 'start_date'])
            ->filter(fn (self $s) => $month === null || ($s->start_date && \Carbon\Carbon::parse($s->start_date)->format('Y-m') === $month))
            ->pluck('id')
            ->all();

        if (!empty($monthSessionIds)) {
            $invMemberIds = TrainingInvitation::whereIn('training_id', $monthSessionIds)
                ->pluck('member_id')
                ->all();
            $dateMemberIds = TrainingDate::whereIn('training_id', $monthSessionIds)
                ->pluck('member_id')
                ->all();
            $ids = array_merge($ids, $invMemberIds, $dateMemberIds);
        }

        return array_values(array_unique(array_filter(
            $ids,
            fn ($id) => is_string($id) && $id !== ''
        )));
    }
}
