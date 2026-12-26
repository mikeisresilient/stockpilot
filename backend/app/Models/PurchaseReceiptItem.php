<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'business_id',
    'purchase_id',
    'purchase_receipt_id',
    'purchase_item_id',
    'quantity_received',
])]
class PurchaseReceiptItem extends Model
{
    // Receipt-line records are historical and are never updated.
    public const UPDATED_AT = null;

    protected function casts(): array
    {
        return [
            'quantity_received' => 'decimal:3',
            'created_at' => 'immutable_datetime',
        ];
    }

    public function receipt(): BelongsTo
    {
        return $this->belongsTo(
            PurchaseReceipt::class,
            'purchase_receipt_id'
        );
    }

    public function purchase(): BelongsTo
    {
        return $this->belongsTo(Purchase::class);
    }

    public function purchaseItem(): BelongsTo
    {
        return $this->belongsTo(PurchaseItem::class);
    }
}
