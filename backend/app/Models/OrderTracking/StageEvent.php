<?php

namespace App\Models\OrderTracking;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use InvalidArgumentException;

class StageEvent extends Model
{
    public $timestamps = false;

    protected $primaryKey = 'event_id';

    protected $fillable = ['deal_id', 'stage', 'event_type', 'actor_user_id', 'payload', 'created_at'];

    protected function casts(): array
    {
        return ['payload' => 'array', 'created_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::creating(function (StageEvent $event): void {
            // The column default uses the MySQL clock, which is local time on
            // some servers; every other timestamp comes from the app (UTC).
            $event->created_at ??= now();

            if ($event->deal_id !== null) {
                return;
            }

            $payload = $event->payload;
            $hasFailureReference = is_array($payload)
                && array_key_exists('bitrix_deal_id', $payload)
                && array_key_exists('deal_number', $payload)
                && array_key_exists('import_failure_id', $payload);

            if ($event->stage !== 'lead_crm'
                || $event->event_type !== 'check.failed'
                || ! $hasFailureReference) {
                throw new InvalidArgumentException(
                    'A stage event without a deal is only valid for a failed Lead CRM import.',
                );
            }
        });
    }

    public function deal(): BelongsTo
    {
        return $this->belongsTo(Deal::class, 'deal_id', 'deal_id');
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_user_id', 'id');
    }
}
