<?php

namespace App\Models\OrderTracking;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Delivery extends Model
{
    protected $primaryKey = 'delivery_id';

    protected $keyType = 'int';

    public $incrementing = true;

    protected $hidden = ['proof_photo_path'];

    protected $fillable = [
        'deal_id',
        'invoice_id',
        'schedule_date',
        'slot',
        'address',
        'personnel',
        'cod_collected_amount',
        'delivered_at',
        'status',
        'box_count',
        'vehicle_type',
        'remarks',
        'proof_photo_path',
    ];

    protected function casts(): array
    {
        return [
            'deal_id' => 'integer',
            'invoice_id' => 'integer',
            'schedule_date' => 'date:Y-m-d',
            'personnel' => 'array',
            'cod_collected_amount' => 'decimal:2',
            'delivered_at' => 'datetime',
            'box_count' => 'integer',
        ];
    }

    public function deal(): BelongsTo
    {
        return $this->belongsTo(Deal::class, 'deal_id', 'deal_id');
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(SalesInvoice::class, 'invoice_id', 'invoice_id');
    }
}
