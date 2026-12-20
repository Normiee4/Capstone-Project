<?php

namespace App\Models\OrderTracking;

use App\Models\User;
use App\Support\ScopeResolvable;
use Illuminate\Database\Eloquent\Builder;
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
        'client_name',
        'client_contact',
        'client_phone',
        'client_email',
        'client_address',
        'sales_agent',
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

    public function salesInvoice(): HasOne
    {
        return $this->hasOne(SalesInvoice::class, 'deal_id', 'deal_id');
    }

    public function purchaseOrders(): HasMany
    {
        return $this->hasMany(PurchaseOrder::class, 'deal_id', 'deal_id');
    }

    public function itemSerials(): HasMany
    {
        return $this->hasMany(ItemSerial::class, 'deal_id', 'deal_id');
    }

    public function deliveries(): HasOne
    {
        return $this->hasOne(Delivery::class, 'deal_id', 'deal_id');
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

            return self::userCanViewOwnScope($this, $user);
        }

        if (in_array($action, ['tracking.approve_process', 'tracking.import.retry'], true)) {
            return $scope === 'all';
        }

        return false;
    }

    public static function scopeVisibleTo(Builder $query, User $user): Builder
    {
        $grant = $user->role?->permissions->firstWhere('action', 'tracking.view');

        if ($grant === null) {
            return $query->whereRaw('1 = 0');
        }

        if ($grant->scope === 'all') {
            return $query;
        }

        if ($grant->scope !== 'own') {
            return $query->whereRaw('1 = 0');
        }

        if (StageAssignment::where('user_id', $user->getKey())->exists()) {
            return $query;
        }

        return $query->where('sales_owner_user_id', $user->getKey());
    }

    public static function userCanViewOwnScope(self $deal, User $user): bool
    {
        if ($deal->sales_owner_user_id !== null
            && (int) $deal->sales_owner_user_id === (int) $user->getKey()) {
            return true;
        }

        return StageAssignment::where('user_id', $user->getKey())->exists();
    }
}
