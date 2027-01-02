<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property string $id
 * @property string $year
 * @property string $grade
 * @property string $section
 * @property string $league_group_id
 * @property string $home
 * @property string $away
 * @property string $status
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 */
class FixtureTeam extends Model
{
    public $incrementing = false;
    protected $keyType = 'string';

    protected $fillable = [
        'id',
        'year',
        'grade',
        'section',
        'league_group_id',
        'home',
        'away',
        'status',
    ];

    public function leagueGroup(): BelongsTo
    {
        return $this->belongsTo(LeagueGroup::class, 'league_group_id');
    }
}
