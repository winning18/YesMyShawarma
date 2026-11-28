<?php

namespace App\Models;

use App\Models\Scopes\BranchScope;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A sale's claim on NHIS or an insurer (R6, 2026-11-28; ClaimService). Amounts in pesewas. */
#[Fillable(['branch_id', 'order_id', 'payer_id', 'member_name', 'member_number', 'ccc_code', 'status', 'amount', 'paid_amount', 'submitted_at', 'paid_at', 'rejection_reason', 'created_by', 'notes'])]
#[ScopedBy([BranchScope::class])]
class Claim extends Model
{
    public const TO_SUBMIT = 'to_submit';

    public const SUBMITTED = 'submitted';

    public const PAID = 'paid';

    public const PART_PAID = 'part_paid';

    public const REJECTED = 'rejected';

    public const STATUSES = [
        self::TO_SUBMIT => 'To submit',
        self::SUBMITTED => 'Submitted',
        self::PART_PAID => 'Part paid',
        self::PAID => 'Paid',
        self::REJECTED => 'Rejected',
    ];

    protected function casts(): array
    {
        return ['amount' => 'integer', 'paid_amount' => 'integer', 'submitted_at' => 'datetime', 'paid_at' => 'datetime'];
    }

    public function items(): HasMany
    {
        return $this->hasMany(ClaimItem::class);
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function payer(): BelongsTo
    {
        return $this->belongsTo(Payer::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function owed(): int
    {
        return $this->status === self::REJECTED ? 0 : max(0, $this->amount - $this->paid_amount);
    }
}
