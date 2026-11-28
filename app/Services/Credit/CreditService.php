<?php

namespace App\Services\Credit;

use App\Exceptions\OrderPlacementException;
use App\Models\CreditAccount;
use App\Models\CreditEntry;
use App\Models\Order;
use App\Models\Refund;
use App\Models\Shift;
use App\Models\User;
use App\Services\Customers\CustomerService;
use App\Services\Modules\ModuleService;
use App\Support\Money;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Customer credit (owner-approved 2026-11-28; plan step R10; the
 * customer_credit module, any business).
 *
 * - The owner and managers open accounts (by the customer's phone) and set
 *   limits; accounts are shared by every branch.
 * - A sale "On account" adds to the balance; over the limit it needs a
 *   manager's Staff ID and PIN (owner). No money comes into the till for it.
 * - Payments: at a till in cash or MoMo (into that till's takings), or in
 *   the back office by bank or cheque (no till).
 * - A return of an account sale comes off the balance, not out of a till.
 * Every change to the balance is an entry; `balance` is never set directly.
 */
class CreditService
{
    public function enabled(): bool
    {
        return app(ModuleService::class)->enabled(ModuleService::CUSTOMER_CREDIT);
    }

    public function open(string $phone, ?string $name, ?string $accountName, string|int|float $limitCedis, User $by, ?string $notes = null): CreditAccount
    {
        $customers = app(CustomerService::class);
        $normalized = $customers->normalizeGhanaPhone($phone);
        if (! $normalized || ! preg_match('/^\+233\d{9}$/', $normalized)) {
            throw ValidationException::withMessages(['phone' => __('Enter the customer\'s phone as 10 digits, e.g. 024-123-4567.')]);
        }
        $customer = $customers->findOrCreateByPhone($normalized, $name);
        if ($customer->creditAccount()->exists()) {
            throw ValidationException::withMessages(['phone' => __(':phone already has an account. Find it in the list to change it.', ['phone' => $customer->phone])]);
        }

        return CreditAccount::create([
            'customer_id' => $customer->id,
            'account_name' => trim((string) $accountName) ?: null,
            'credit_limit' => Money::toPesewas($limitCedis),
            'balance' => 0,
            'is_active' => true,
            'notes' => $notes,
            'created_by' => $by->id,
        ]);
    }

    /**
     * Before a sale on account: an open account, and within the limit
     * unless a manager approved going over it.
     */
    public function assertCanCharge(CreditAccount $account, int $amount, ?int $approvedBy): void
    {
        if (! $account->is_active) {
            throw new OrderPlacementException(__(':name\'s account is closed. Ask a manager.', ['name' => $account->displayName()]));
        }
        if ($amount > $account->available() && $approvedBy === null) {
            throw new OrderPlacementException(__('This takes :name over their credit limit: GH₵:available left of GH₵:limit. A manager can approve it, or take part payment.', [
                'name' => $account->displayName(),
                'available' => number_format($account->available() / 100, 2),
                'limit' => number_format($account->credit_limit / 100, 2),
            ]));
        }
    }

    public function charge(Order $order, CreditAccount $account, int $amount, int $by, ?int $approvedBy): CreditEntry
    {
        return $this->entry($account, $order->branch_id, CreditEntry::SALE, $amount, $by, [
            'order_id' => $order->id,
            'note' => $approvedBy ? __('Over the limit, approved by :name', ['name' => User::find($approvedBy)?->name]) : null,
        ]);
    }

    /**
     * A payment: at a till (cash or MoMo, $shift set) or by bank or cheque.
     */
    public function recordPayment(CreditAccount $account, string|int|float $cedis, string $method, int $branchId, User $by, ?Shift $shift = null, ?string $reference = null): CreditEntry
    {
        $amount = Money::toPesewas($cedis);
        if ($amount <= 0) {
            throw ValidationException::withMessages(['amount' => __('Enter the amount paid, more than 0.')]);
        }
        if (! in_array($method, ['cash', 'momo', 'bank', 'cheque'], true)) {
            throw ValidationException::withMessages(['method' => __('Choose how it was paid.')]);
        }

        return $this->entry($account, $branchId, CreditEntry::PAYMENT, -$amount, $by->id, ['method' => $method, 'shift_id' => $shift?->id, 'reference' => trim((string) $reference) ?: null]);
    }

    /** A return of an account sale (CounterReturnService): off the balance. */
    public function refund(Refund $refund, User $by): ?CreditEntry
    {
        $order = Order::withoutGlobalScopes()->find($refund->order_id);
        $account = $order?->customer?->creditAccount;
        if (! $order || $order->payment_method !== Order::ON_ACCOUNT || ! $account) {
            return null;
        }

        return $this->entry($account, $order->branch_id, CreditEntry::REFUND, -$refund->amount, $by->id, ['order_id' => $order->id, 'note' => __('Return on :reference', ['reference' => $order->reference])]);
    }

    /** @param  string|int|float  $cedis  + owes more, − owes less */
    public function adjust(CreditAccount $account, string|int|float $cedis, string $note, int $branchId, User $by): CreditEntry
    {
        $amount = Money::toPesewas(abs((float) $cedis)) * ((float) $cedis < 0 ? -1 : 1);
        if ($amount === 0 || trim($note) === '') {
            throw ValidationException::withMessages(['note' => __('An adjustment needs an amount and a reason.')]);
        }

        return $this->entry($account, $branchId, CreditEntry::ADJUSTMENT, $amount, $by->id, ['note' => trim($note)]);
    }

    /** Payments taken at a till: part of its takings. */
    public function tillPayments(Shift $shift): int
    {
        return (int) -CreditEntry::where('shift_id', $shift->id)->where('type', CreditEntry::PAYMENT)->sum('amount');
    }

    /** @return array{opening: int, entries: Collection<int, CreditEntry>, closing: int} */
    public function statement(CreditAccount $account, CarbonInterface $from, CarbonInterface $to): array
    {
        $opening = (int) $account->entries()->where('created_at', '<', $from)->sum('amount');
        $entries = $account->entries()->with(['order:id,reference', 'recorder:id,name'])->whereBetween('created_at', [$from, $to])->orderBy('created_at')->orderBy('id')->get();

        return ['opening' => $opening, 'entries' => $entries, 'closing' => $opening + (int) $entries->sum('amount')];
    }

    /**
     * How old what each account owes is: payments and credits clear the
     * oldest sales first.
     *
     * @return array{0_30: int, 31_60: int, 61_90: int, over_90: int, last_payment: ?CarbonInterface}
     */
    public function ageing(CreditAccount $account): array
    {
        $entries = $account->entries()->orderBy('created_at')->orderBy('id')->get();
        $credit = (int) -$entries->where('amount', '<', 0)->sum('amount');
        $buckets = ['0_30' => 0, '31_60' => 0, '61_90' => 0, 'over_90' => 0];

        foreach ($entries->where('amount', '>', 0) as $debit) {
            $left = $debit->amount;
            $used = min($left, $credit);
            $credit -= $used;
            $left -= $used;
            if ($left > 0) {
                $days = $debit->created_at->diffInDays(now());
                $buckets[$days <= 30 ? '0_30' : ($days <= 60 ? '31_60' : ($days <= 90 ? '61_90' : 'over_90'))] += $left;
            }
        }

        return [...$buckets, 'last_payment' => $entries->where('type', CreditEntry::PAYMENT)->last()?->created_at];
    }

    /** @param  array<string, mixed>  $extra */
    private function entry(CreditAccount $account, int $branchId, string $type, int $amount, int $by, array $extra = []): CreditEntry
    {
        return DB::transaction(function () use ($account, $branchId, $type, $amount, $by, $extra) {
            $locked = CreditAccount::whereKey($account->id)->lockForUpdate()->firstOrFail();
            $entry = $locked->entries()->create([...$extra, 'branch_id' => $branchId, 'type' => $type, 'amount' => $amount, 'recorded_by' => $by, 'created_at' => now()]);
            $locked->update(['balance' => $locked->balance + $amount]);
            $account->setRawAttributes($locked->getAttributes(), true);

            return $entry;
        });
    }
}
