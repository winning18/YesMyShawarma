<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A scheme's price (and its code) for a product or one of its packs (R6). No row: not covered. */
#[Fillable(['payer_id', 'menu_item_id', 'product_pack_id', 'code', 'price'])]
class PayerPrice extends Model
{
    protected function casts(): array
    {
        return ['price' => 'integer'];
    }

    public function menuItem(): BelongsTo
    {
        return $this->belongsTo(MenuItem::class);
    }

    public function pack(): BelongsTo
    {
        return $this->belongsTo(ProductPack::class, 'product_pack_id');
    }
}
