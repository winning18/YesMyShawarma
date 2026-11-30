<?php

namespace App\Services\Notifications;

use App\Contracts\PushNotifier;
use App\Jobs\SendSms;
use App\Models\Branch;
use App\Models\PushSubscription;
use App\Models\StockItem;
use App\Models\User;
use App\Services\Branches\BranchContext;
use Illuminate\Support\Collection;

/**
 * Stock alerts: low stock and expiry (owner, 2026-11-30). One place for the
 * message copy, same reasoning as CustomerOrderNotifier.
 *
 * - SMS: owners only, as before (texts cost the business money). Owner is
 *   looked up globally (BranchContext::usersWithRole('owner', null)), same
 *   lookup EscalateUnacknowledgedOrders uses, since owner's role assignment
 *   is anchored at one branch but they should hear about every branch.
 *   Sent whenever an Arkesel key is set, Customer SMS module or not
 *   (owner, 2026-11-30: owner alerts are operations, not customer texts).
 * - Browser push: owners, and the general managers and managers of the
 *   branch, on every device they've allowed notifications on. Opens the
 *   dashboard, whose Stock alerts panel lists what needs doing.
 */
class StockAlertNotifier
{
    public function __construct(
        private readonly BranchContext $branches,
        private readonly PushNotifier $push,
    ) {}

    public function lowStock(StockItem $item): void
    {
        $message = "Low stock at {$item->branch->name}: {$item->name} is down to {$item->quantity} {$item->unit}.";

        $this->text($message, ['stock_item_id' => $item->id]);
        $this->pushTo($item->branch_id, __('Low stock: :name', ['name' => $item->name]), $message, ['stock_item_id' => $item->id]);
    }

    /** A branch's batches expired or expiring within the warning days (ExpiryAlertsCommand). Returns the message. */
    public function expiry(Branch $branch, int $soon, int $expired, int $days): string
    {
        $message = __('Expiry at :branch: :soon batches expire within :days days, :expired already expired. See Stock, Expiry.', [
            'branch' => $branch->name, 'soon' => $soon, 'days' => $days, 'expired' => $expired,
        ]);

        $this->text($message, ['branch_id' => $branch->id]);
        $this->pushTo($branch->id, __('Expiry at :branch', ['branch' => $branch->name]), $message, ['branch_id' => $branch->id]);

        return $message;
    }

    /** Owners, and the branch's general managers and managers: who hears about a branch's stock. */
    public function audience(int $branchId): Collection
    {
        return $this->branches->usersWithRole('owner', null)
            ->merge($this->branches->usersWithRole('general_manager', $branchId))
            ->merge($this->branches->usersWithRole('manager', $branchId))
            ->unique('id')->values();
    }

    /** @param  array<string, int>  $meta */
    private function text(string $message, array $meta): void
    {
        // A missing phone number must never take the request down with it —
        // same reasoning as ArkeselNotifier swallowing delivery failures.
        foreach ($this->branches->usersWithRole('owner', null) as $owner) {
            if ($owner->phone) {
                // Queued: this runs inside the staff member's "accept order" request.
                SendSms::dispatch($owner->phone, $message, $meta);
            }
        }
    }

    /** @param  array<string, int>  $data */
    private function pushTo(int $branchId, string $title, string $body, array $data): void
    {
        $userIds = $this->audience($branchId)->map(fn (User $u) => $u->id);
        $subscriptions = PushSubscription::whereIn('user_id', $userIds)->get();
        if ($subscriptions->isNotEmpty()) {
            $this->push->notify($subscriptions, $title, $body, [...$data, 'url' => route('dashboard.performance')]);
        }
    }
}
