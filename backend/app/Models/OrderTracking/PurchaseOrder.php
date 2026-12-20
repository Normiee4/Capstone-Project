<?php

namespace App\Models\OrderTracking;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PurchaseOrder extends Model
{
    use HasFactory;

    protected $primaryKey = 'po_id';

    protected $keyType = 'int';

    public $incrementing = true;

    protected $fillable = [
        'deal_id',
        'po_number',
        'source_type',
        'supplier_id',
        'payment_term_id',
        'ewt',
        'request_date',
        'encoded_by',
        'delivery_days',
        'ship_to',
        'salesperson_name',
        'deal_remark',
        'status',
        'replaces_po_id',
        'long_description',
    ];

    protected function casts(): array
    {
        return [
            'deal_id' => 'integer',
            'supplier_id' => 'integer',
            'payment_term_id' => 'integer',
            'ewt' => 'boolean',
            'request_date' => 'date',
            'encoded_by' => 'integer',
            'delivery_days' => 'integer',
            'po_paid' => 'boolean',
            'replaces_po_id' => 'integer',
        ];
    }

    public function deal(): BelongsTo
    {
        return $this->belongsTo(Deal::class, 'deal_id', 'deal_id');
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class, 'supplier_id', 'supplier_id');
    }

    public function encoder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'encoded_by', 'id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(PurchaseOrderItem::class, 'po_id', 'po_id');
    }

    public function replaces(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrder::class, 'replaces_po_id', 'po_id');
    }

    public function receivingReports(): HasMany
    {
        return $this->hasMany(ReceivingReport::class, 'po_id', 'po_id');
    }

    public function itemSerials(): HasMany
    {
        return $this->hasMany(ItemSerial::class, 'po_id', 'po_id');
    }
}
