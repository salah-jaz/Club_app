<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property string $id
 * @property string $name
 * @property string|null $date
 * @property array|null $proposed_dates
 * @property array|null $proposal_slot_limits
 * @property string $league_group_id
 * @property string $match_type
 * @property string $venue_type
 * @property string $opposition_club
 * @property string $team_name
 * @property string $grade
 * @property string $status
 * @property string|null $club_location
 * @property string|null $home_captain_email
 * @property string|null $opposition_captain_email
 * @property bool $email_sent
 * @property \Illuminate\Support\Carbon|null $email_sent_at
 * @property string|null $proposal_token
 * @property bool $proposal_sent
 * @property \Illuminate\Support\Carbon|null $proposal_sent_at
 * @property \Illuminate\Support\Carbon|null $proposal_expires_at
 * @property string|null $proposal_selected_date
 * @property \Illuminate\Support\Carbon|null $proposal_responded_at
 * @property string|null $proposal_responded_by
 * @property bool $proposal_locked
 * @property string|null $play_schedule_id
 * @property string|null $result
 * @property string|null $home_team_name
 * @property int|null $home_total_matches
 * @property int|null $home_total_games
 * @property int|null $home_total_points
 * @property string|null $visiting_team_name
 * @property int|null $visiting_total_matches
 * @property int|null $visiting_total_games
 * @property int|null $visiting_total_points
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 */
class Fixture extends Model
{
    public $incrementing = false;
    protected $keyType = 'string';

    protected $fillable = [
        'id',
        'name',
        'date',
        'proposed_dates',
        'proposal_slot_limits',
        'league_group_id',
        'match_type',
        'venue_type',
        'opposition_club',
        'team_name',
        'club_location',
        'home_captain_email',
        'opposition_captain_email',
        'email_sent',
        'email_sent_at',
        'proposal_token',
        'proposal_sent',
        'proposal_sent_at',
        'proposal_expires_at',
        'proposal_selected_date',
        'proposal_responded_at',
        'proposal_responded_by',
        'proposal_locked',
        'play_schedule_id',
        'grade',
        'status',
        'result',
        'home_team_name',
        'home_total_matches',
        'home_total_games',
        'home_total_points',
        'visiting_team_name',
        'visiting_total_matches',
        'visiting_total_games',
        'visiting_total_points',
    ];

    protected $hidden = [
        'proposal_token',
    ];

    protected $casts = [
        'proposed_dates' => 'array',
        'proposal_slot_limits' => 'array',
        'email_sent' => 'boolean',
        'email_sent_at' => 'datetime',
        'proposal_sent' => 'boolean',
        'proposal_sent_at' => 'datetime',
        'proposal_expires_at' => 'datetime',
        'proposal_responded_at' => 'datetime',
        'proposal_locked' => 'boolean',
    ];

    public function leagueGroup(): BelongsTo
    {
        return $this->belongsTo(LeagueGroup::class, 'league_group_id');
    }

    public function playSchedule(): BelongsTo
    {
        return $this->belongsTo(PlaySchedule::class, 'play_schedule_id');
    }
}
