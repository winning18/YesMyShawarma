<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A line on a credit account (R10): + a sale on account, − a payment or refund; an adjustment either way. */
#[Fillable(['credit_account_id', 'branch_id', 'type', 'amount', 'order_id', 'method', 'shift_id', 'reference', 'recorded_by', 'note', 'created_at'])]
class CreditEntry extends Model
{
    public const SALE = 'sale';

    public const PAYMENT = 'payment';

    public const REFUND = 'refund';

    public const ADJUSTMENT = 'adjustment';

    public $timestamps = false;

    protected function casts(): array
    {
        return ['amount' => 'integer', 'created_at' => 'datetime'];
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(CreditAccount::class, 'credit_account_id');
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class)->withoutGlobalScopes();
    }

    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }
}
