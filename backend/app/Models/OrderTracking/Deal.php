<?php

namespace App\Models\OrderTracking;

use App\Models\User;
use App\Support\ScopeResolvable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Deal extends Model implements ScopeResolvable
{
    use HasFactory;

    protected $primaryKey = 'deal_id';
    protected $keyType = 'int';
    public $incrementing = true;

    protected $fillable = [
        'deal_id',
        'deal_number',
        'bitrix_deal_id',
        'bitrix_client_ref',
        'sales_owner_user_id',
        'status',
        'imported_at',
    ];

    protected function casts(): array
    {
        return [
            'sales_owner_user_id' => 'integer',
            'imported_at' => 'datetime',
        ];
    }

    public function salesOwner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sales_owner_user_id', 'id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(DealItem::class, 'deal_id', 'deal_id');
    }

    public function stages(): HasMany
    {
        return $this->hasMany(DealStage::class, 'deal_id', 'deal_id');
    }

    public function stageEvents(): HasMany
    {
        return $this->hasMany(StageEvent::class, 'deal_id', 'deal_id');
    }

    public function review(): HasOne
    {
        return $this->hasOne(DealReview::class, 'deal_id', 'deal_id');
    }

    public function resolveScope(User $user, string $action, string $scope): bool
    {
        if ($action === 'tracking.view') {
            if ($scope === 'all') {
                return true;
            }
            if ($scope !== 'own') {
                return false;
            }

            if ($this->sales_owner_user_id !== null
                && (int) $this->sales_owner_user_id === (int) $user->getKey()) {
                return true;
            }

            return StageAssignment::where('user_id', $user->getKey())->exists();
        }

        if (in_array($action, ['tracking.approve_process', 'tracking.import.retry'], true)) {
            return $scope === 'all';
        }

        return false;
    }
}
