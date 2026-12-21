<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\BelongsToRestaurant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One line in the stock ledger. Quantity is signed: + comes in, - goes out. */
class StockMovement extends Model
{
    use BelongsToRestaurant;

    public const OPENING = 'opening';

    public const PURCHASE = 'purchase';

    public const PURCHASE_CANCEL = 'purchase_cancel';

    public const SALE = 'sale';

    public const SALE_REVERSAL = 'sale_reversal';

    public const WASTAGE = 'wastage';

    public const ADJUSTMENT = 'adjustment';

    public const TYPES = [
        self::OPENING => 'Opening stock',
        self::PURCHASE => 'Purchase',
        self::PURCHASE_CANCEL => 'Purchase cancelled',
        self::SALE => 'Used in sales',
        self::SALE_REVERSAL => 'Bill cancelled',
        self::WASTAGE => 'Wastage',
        self::ADJUSTMENT => 'Stock count',
    ];

    protected $fillable = [
        'restaurant_id', 'inventory_item_id', 'moved_at', 'type', 'quantity', 'balance_after',
        'purchase_id', 'invoice_id', 'note', 'created_by',
    ];

    protected function casts(): array
    {
        return ['moved_at' => 'datetime', 'quantity' => 'decimal:3', 'balance_after' => 'decimal:3'];
    }

    /** @return BelongsTo<InventoryItem, $this> */
    public function inventoryItem(): BelongsTo
    {
        return $this->belongsTo(InventoryItem::class);
    }

    /** @return BelongsTo<Invoice, $this> */
    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    /** @return BelongsTo<Purchase, $this> */
    public function purchase(): BelongsTo
    {
        return $this->belongsTo(Purchase::class);
    }
}
