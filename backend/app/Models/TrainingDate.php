<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property string $id
 * @property string $training_id
 * @property string $member_id
 * @property string|\Illuminate\Support\Carbon|null $date
 * @property bool|null $attended
 * @property string|null $refund_status
 * @property float|null $refund_amount
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 */
class TrainingDate extends Model
{
    public $incrementing = false;
    protected $keyType = 'string';

    protected $fillable = [
        'id',
        'training_id',
        'member_id',
        'date',
        'attended',
        'refund_status',
        'refund_amount',
    ];

    protected $casts = [
        'attended' => 'boolean',
        'refund_amount' => 'float',
    ];

    public function training(): BelongsTo
    {
        return $this->belongsTo(Training::class);
    }

    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class);
    }
}
