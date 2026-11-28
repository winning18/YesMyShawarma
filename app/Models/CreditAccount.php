<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A customer's credit account (R10, 2026-11-28; CreditService): shared by
 * every branch. `balance` is what's owed (pesewas), kept in step with its
 * entries; never written directly.
 */
#[Fillable(['customer_id', 'account_name', 'credit_limit', 'balance', 'is_active', 'notes', 'created_by'])]
class CreditAccount extends Model
{
    protected function casts(): array
    {
        return ['credit_limit' => 'integer', 'balance' => 'integer', 'is_active' => 'boolean'];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function entries(): HasMany
    {
        return $this->hasMany(CreditEntry::class);
    }

    public function displayName(): string
    {
        return $this->account_name ?: ($this->customer?->name ?: $this->customer?->phone ?? '');
    }

    /** What can still be charged before the limit. */
    public function available(): int
    {
        return max(0, $this->credit_limit - $this->balance);
    }
}
