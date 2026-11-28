<?php

namespace App\Models;

use App\Models\Scopes\BranchScope;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One unit's serial or IMEI (R9, 2026-11-28; SerialService): where it is,
 * and once sold, the sale line and its warranty end date.
 */
#[Fillable(['menu_item_id', 'branch_id', 'serial', 'status', 'purchase_order_item_id', 'order_item_id', 'sold_at', 'warranty_until'])]
#[ScopedBy([BranchScope::class])]
class SerialNumber extends Model
{
    public const IN_STOCK = 'in_stock';

    public const IN_TRANSIT = 'in_transit';

    public const SOLD = 'sold';

    public const WRITTEN_OFF = 'written_off';

    protected function casts(): array
    {
        return ['sold_at' => 'datetime', 'warranty_until' => 'date'];
    }

    public function menuItem(): BelongsTo
    {
        return $this->belongsTo(MenuItem::class)->withTrashed();
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function orderItem(): BelongsTo
    {
        return $this->belongsTo(OrderItem::class);
    }
}
