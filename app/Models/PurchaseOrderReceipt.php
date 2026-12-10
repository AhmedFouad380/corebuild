<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One delivery recorded on site, with photos. Written only by MaterialSupplyService::receive().
 */
class PurchaseOrderReceipt extends Model
{
    public const DISK = 'public';

    protected $guarded = ['id'];

    protected $casts = [
        'received_at' => 'datetime',
        'photos' => 'array',
    ];

    public function order(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrder::class, 'purchase_order_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(PurchaseOrderReceiptItem::class);
    }

    public function receiver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'received_by');
    }
}
