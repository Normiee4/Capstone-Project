<?php

namespace App\Models\OrderTracking;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StageComment extends Model
{
    public const UPDATED_AT = null;

    protected $primaryKey = 'comment_id';

    protected $fillable = ['deal_id', 'stage', 'user_id', 'body', 'mentioned_user_ids'];

    protected function casts(): array
    {
        return ['mentioned_user_ids' => 'array'];
    }

    public function deal(): BelongsTo
    {
        return $this->belongsTo(Deal::class, 'deal_id', 'deal_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
