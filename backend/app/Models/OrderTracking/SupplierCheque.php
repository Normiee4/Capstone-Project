<?php

namespace App\Models\OrderTracking;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SupplierCheque extends Model
{
    public const UPDATED_AT = null;

    protected $primaryKey = 'cheque_id';

    protected $fillable = ['po_id', 'cheque_number', 'cheque_date', 'bank', 'payee', 'amount', 'created_by'];

    protected function casts(): array
    {
        return ['cheque_date' => 'date', 'amount' => 'decimal:2'];
    }

    public function purchaseOrder(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrder::class, 'po_id', 'po_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
