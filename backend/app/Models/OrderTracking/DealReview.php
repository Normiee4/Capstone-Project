<?php

namespace App\Models\OrderTracking;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DealReview extends Model
{
    protected $primaryKey = 'deal_review_id';

    protected $keyType = 'int';

    public $incrementing = true;

    protected $fillable = [
        'deal_review_id',
        'deal_id',
        'remarks',
        'service_only',
        'validated_by',
        'approved_by',
        'validated_at',
        'approved_at',
        'hold_reason',
        'held_by',
        'held_at',
        'return_reason',
    ];

    protected function casts(): array
    {
        return [
            'deal_id' => 'integer',
            'service_only' => 'boolean',
            'validated_by' => 'integer',
            'approved_by' => 'integer',
            'validated_at' => 'datetime',
            'approved_at' => 'datetime',
            'held_by' => 'integer',
            'held_at' => 'datetime',
        ];
    }

    public function deal(): BelongsTo
    {
        return $this->belongsTo(Deal::class, 'deal_id', 'deal_id');
    }

    public function validator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'validated_by', 'id');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by', 'id');
    }

    public function holder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'held_by', 'id');
    }

    /**
     * The review as the API shows it.
     *
     * @return array<string, int|bool|string|null>
     */
    public function summary(): array
    {
        return [
            'deal_review_id' => $this->deal_review_id,
            'deal_id' => $this->deal_id,
            'remarks' => $this->remarks,
            'service_only' => $this->service_only,
            'validated_by' => $this->validated_by,
            'validated_by_name' => self::userName($this->validated_by),
            'validated_at' => $this->validated_at?->toISOString(),
            'approved_by' => $this->approved_by,
            'approved_by_name' => self::userName($this->approved_by),
            'approved_at' => $this->approved_at?->toISOString(),
            'hold_reason' => $this->hold_reason,
            'held_by' => $this->held_by,
            'held_by_name' => self::userName($this->held_by),
            'held_at' => $this->held_at?->toISOString(),
        ];
    }

    // Read by id, not through the relations: the ids change during validate,
    // approve and hold, and a relation loaded earlier would show the old user.
    private static function userName(?int $userId): ?string
    {
        return $userId === null ? null : User::whereKey($userId)->value('name');
    }
}
