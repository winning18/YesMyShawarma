<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A branch's own price for a product, or one of its packs (product_pack_id),
 * and its own online price; pesewas (owner, 2026-11-30; BranchPriceService).
 * Not branch-scoped: price screens read every branch at once.
 */
#[Fillable(['branch_id', 'menu_item_id', 'product_pack_id', 'price', 'online_price'])]
class BranchPrice extends Model
{
    protected function casts(): array
    {
        return ['price' => 'integer', 'online_price' => 'integer'];
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function menuItem(): BelongsTo
    {
        return $this->belongsTo(MenuItem::class);
    }
}
