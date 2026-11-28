<?php

namespace App\Services\Insurance;

use App\Models\Claim;
use App\Models\ClaimItem;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payer;
use App\Models\User;
use App\Services\Orders\Data\PayerData;
use App\Support\Money;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * A pharmacy's NHIS and insurance claims (owner-approved 2026-11-28; plan
 * step R6): made with the sale, then submitted (by hand or the export),
 * paid in full or in part, or rejected with a reason. The owner and
 * managers handle them (orders.refund). Each step writes an order_events
 * bookkeeping row on the sale.
 */
class ClaimService
{
    /** @param  list<array{0: OrderItem, 1: array<string, mixed>}>  $lines  each order item with its priced row */
    public function createFor(Order $order, Payer $payer, PayerData $member, array $lines, ?int $createdBy): ?Claim
    {
        $covered = array_filter($lines, fn ($pair) => ($pair[1]['claim_amount'] ?? 0) > 0);
        if ($covered === []) {
            return null;
        }

        $claim = Claim::create([
            'branch_id' => $order->branch_id,
            'order_id' => $order->id,
            'payer_id' => $payer->id,
            'member_name' => $member->memberName,
            'member_number' => $member->memberNumber,
            'ccc_code' => $member->cccCode,
            'status' => Claim::TO_SUBMIT,
            'amount' => $order->claim_total,
            'created_by' => $createdBy ?? $order->events()->value('actor_id'),
        ]);

        foreach ($covered as [$item, $row]) {
            ClaimItem::create([
                'claim_id' => $claim->id,
                'order_item_id' => $item->id,
                'code' => $row['payer_code'] ?? null,
                'quantity' => $item->quantity,
                'unit_price' => $item->unit_price_snapshot,
                'amount' => $row['claim_amount'],
            ]);
        }

        return $claim;
    }

    /** @param  Collection<int, Claim>  $claims */
    public function markSubmitted(Collection $claims, User $by): int
    {
        $count = 0;
        foreach ($claims->where('status', Claim::TO_SUBMIT) as $claim) {
            $claim->update(['status' => Claim::SUBMITTED, 'submitted_at' => now()]);
            $this->event($claim, $by, 'claim_submitted');
            $count++;
        }

        return $count;
    }

    public function recordPayment(Claim $claim, string|int|float $cedis, User $by): Claim
    {
        $amount = Money::toPesewas($cedis);
        if (in_array($claim->status, [Claim::PAID, Claim::REJECTED], true)) {
            throw ValidationException::withMessages(['amount' => __('This claim is already :status.', ['status' => strtolower(__(Claim::STATUSES[$claim->status]))])]);
        }
        if ($amount <= 0 || $amount > $claim->owed()) {
            throw ValidationException::withMessages(['amount' => __('Enter the amount received, up to the GH₵:owed still owed.', ['owed' => number_format($claim->owed() / 100, 2)])]);
        }

        return DB::transaction(function () use ($claim, $amount, $by) {
            $paid = $claim->paid_amount + $amount;
            $claim->update([
                'paid_amount' => $paid,
                'status' => $paid >= $claim->amount ? Claim::PAID : Claim::PART_PAID,
                'paid_at' => now(),
                'submitted_at' => $claim->submitted_at ?? now(),
            ]);
            $this->event($claim, $by, 'claim_paid', ['amount' => $amount]);

            return $claim;
        });
    }

    public function reject(Claim $claim, string $reason, User $by): Claim
    {
        if (in_array($claim->status, [Claim::PAID, Claim::REJECTED], true)) {
            throw ValidationException::withMessages(['reason' => __('This claim is already settled.')]);
        }
        $claim->update(['status' => Claim::REJECTED, 'rejection_reason' => trim($reason)]);
        $this->event($claim, $by, 'claim_rejected', ['reason' => trim($reason)]);

        return $claim;
    }

    /**
     * A scheme's claims for a month, line by line, for submitting.
     *
     * @return list<list<string>>
     */
    public function exportRows(Payer $payer, int $branchId, string $month): array
    {
        $rows = [['Claim', 'Sale', 'Date', 'Member name', 'Member number', 'CCC', 'Code', 'Item', 'Quantity', 'Unit price', 'Amount claimed', 'Status']];
        foreach ($this->forMonth($payer, $branchId, $month) as $claim) {
            foreach ($claim->items as $item) {
                $rows[] = [
                    (string) $claim->id, $claim->order->reference, $claim->created_at->timezone('Africa/Accra')->format('Y-m-d'),
                    $claim->member_name, $claim->member_number, (string) $claim->ccc_code, (string) $item->code,
                    $item->orderItem?->name_snapshot ?? '', (string) $item->quantity,
                    number_format($item->unit_price / 100, 2, '.', ''), number_format($item->amount / 100, 2, '.', ''),
                    __(Claim::STATUSES[$claim->status]),
                ];
            }
        }

        return $rows;
    }

    /** @return Collection<int, Claim> */
    public function forMonth(Payer $payer, int $branchId, string $month): Collection
    {
        $start = Carbon::createFromFormat('Y-m', $month, 'Africa/Accra')->startOfMonth();

        return Claim::where('branch_id', $branchId)->where('payer_id', $payer->id)
            ->whereBetween('created_at', [$start->copy()->utc(), $start->copy()->endOfMonth()->utc()])
            ->with(['order:id,reference', 'items.orderItem:id,name_snapshot'])->orderBy('id')->get();
    }

    /** @return Collection<int, object{payer: string, claims: int, claimed: int, paid: int, owed: int}> what each scheme still owes */
    public function owedByPayer(int $branchId): Collection
    {
        return Claim::where('branch_id', $branchId)->whereNotIn('status', [Claim::REJECTED, Claim::PAID])->with('payer:id,name')->get()
            ->groupBy('payer_id')->map(fn (Collection $c) => (object) [
                'payer' => $c->first()->payer->name,
                'claims' => $c->count(),
                'claimed' => (int) $c->sum('amount'),
                'paid' => (int) $c->sum('paid_amount'),
                'owed' => (int) $c->sum(fn (Claim $x) => $x->owed()),
            ])->sortByDesc('owed')->values();
    }

    private function event(Claim $claim, User $by, string $action, array $meta = []): void
    {
        $order = $claim->order()->withoutGlobalScopes()->first();
        $order?->events()->create([
            'from_status' => $order->status,
            'to_status' => $order->status,
            'actor_type' => 'staff',
            'actor_id' => $by->id,
            'meta' => ['action' => $action, 'claim_id' => $claim->id, ...$meta],
        ]);
    }
}
