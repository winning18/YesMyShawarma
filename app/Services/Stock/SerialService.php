<?php

namespace App\Services\Stock;

use App\Models\MenuItem;
use App\Models\OrderItem;
use App\Models\SerialNumber;
use App\Services\Modules\ModuleService;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Serial numbers and warranty (owner-approved 2026-11-28; plan step R9;
 * the serials module, shops and pharmacies). Every unit of a product with
 * serials has its serial or IMEI recorded:
 *
 * - received: one serial per unit, scanned in (PurchaseOrderService);
 * - on the shelf before this was switched on: added once from the product's
 *   stock page (owner) — until then it can't be sold;
 * - sold: only by scanning its serial (owner: never without), which marks
 *   it sold on that sale line with its warranty end date;
 * - returned: back in stock, or written off if damaged;
 * - transferred: in transit when sent, at the other branch when it confirms.
 * The stock count stays a number; serials say which units those are.
 */
class SerialService
{
    public function tracks(?MenuItem $product): bool
    {
        return $product !== null && $product->tracks_serials && app(ModuleService::class)->enabled(ModuleService::SERIALS);
    }

    /**
     * Cleans a typed or scanned list (one per line, or commas) and checks
     * it's new to the system and the right count.
     *
     * @return list<string>
     */
    public function parse(string|array $serials, ?int $expected = null, string $field = 'serials', string $for = ''): array
    {
        $list = is_array($serials) ? $serials : preg_split('/[\s,;]+/', $serials);
        $list = array_values(array_filter(array_map(fn ($s) => strtoupper(trim((string) $s)), $list), fn ($s) => $s !== ''));

        $dupes = array_unique(array_diff_assoc($list, array_unique($list)));
        if ($dupes !== []) {
            throw ValidationException::withMessages([$field => __(':for:serial is in the list twice. Each unit has its own serial.', ['for' => $for ? $for.': ' : '', 'serial' => reset($dupes)])]);
        }
        if ($expected !== null && count($list) !== $expected) {
            throw ValidationException::withMessages([$field => trans_choice(':for:count serial for :expected units. Scan one for each unit.|:for:count serials for :expected units. Scan one for each unit.', count($list), ['for' => $for ? $for.': ' : '', 'expected' => $expected])]);
        }
        foreach ($list as $serial) {
            if (mb_strlen($serial) > 60 || ! preg_match('/^[A-Z0-9\-\/]+$/', $serial)) {
                throw ValidationException::withMessages([$field => __(':serial doesn\'t look like a serial or IMEI. Scan it again.', ['serial' => $serial])]);
            }
        }

        return $list;
    }

    /** @param  list<string>  $serials */
    public function register(MenuItem $product, int $branchId, array $serials, ?int $purchaseOrderItemId = null, string $field = 'serials'): void
    {
        $taken = SerialNumber::withoutGlobalScopes()->whereIn('serial', $serials)->pluck('serial');
        if ($taken->isNotEmpty()) {
            throw ValidationException::withMessages([$field => __(':serial is already in the system. Check it\'s the right unit.', ['serial' => $taken->first()])]);
        }

        foreach ($serials as $serial) {
            SerialNumber::create(['menu_item_id' => $product->id, 'branch_id' => $branchId, 'serial' => $serial, 'status' => SerialNumber::IN_STOCK, 'purchase_order_item_id' => $purchaseOrderItemId]);
        }
    }

    /** A serial on the shelf here, ready to sell. */
    public function inStock(string $serial, int $branchId): ?SerialNumber
    {
        return SerialNumber::withoutGlobalScopes()->with('menuItem')
            ->where('serial', strtoupper(trim($serial)))->where('branch_id', $branchId)->where('status', SerialNumber::IN_STOCK)->first();
    }

    /**
     * The sale line's units: each serial marked sold, with its warranty.
     *
     * @param  list<string>  $serials
     */
    public function sell(OrderItem $line, int $branchId, array $serials): void
    {
        $product = $line->menuItem;
        foreach ($serials as $serial) {
            $unit = SerialNumber::withoutGlobalScopes()->where('serial', $serial)->lockForUpdate()->first();
            if (! $unit || $unit->status !== SerialNumber::IN_STOCK || $unit->branch_id !== $branchId || $unit->menu_item_id !== $product->id) {
                throw ValidationException::withMessages(['serials' => __(':serial isn\'t a :name on the shelf here. Scan the unit you\'re selling.', ['serial' => $serial, 'name' => $product->name])]);
            }
            $unit->update([
                'status' => SerialNumber::SOLD,
                'order_item_id' => $line->id,
                'sold_at' => now(),
                'warranty_until' => $product->warranty_months ? now('Africa/Accra')->addMonths($product->warranty_months)->toDateString() : null,
            ]);
        }
    }

    /** A returned line's units: back in stock, or written off if damaged. */
    public function giveBack(OrderItem $line, int $quantity, bool $restock): void
    {
        SerialNumber::withoutGlobalScopes()->where('order_item_id', $line->id)->where('status', SerialNumber::SOLD)
            ->latest('sold_at')->limit($quantity)->get()
            ->each(fn (SerialNumber $s) => $s->update(['status' => $restock ? SerialNumber::IN_STOCK : SerialNumber::WRITTEN_OFF, 'warranty_until' => null]));
    }

    /**
     * A transfer: the units that arrived move to the receiving branch. They
     * stay recorded at the sender until then; a phone is only sold by
     * scanning it, so one that has left can't be sold there by mistake.
     *
     * @param  list<string>  $serials
     */
    public function arrive(MenuItem $product, int $fromBranchId, int $toBranchId, array $serials): void
    {
        foreach ($serials as $serial) {
            $unit = $this->inStock($serial, $fromBranchId);
            if (! $unit || $unit->menu_item_id !== $product->id) {
                throw ValidationException::withMessages(['received' => __(':serial isn\'t a :name recorded at the sending branch. Check the unit.', ['serial' => $serial, 'name' => $product->name])]);
            }
            $unit->update(['branch_id' => $toBranchId]);
        }
    }

    /** @return Collection<int, SerialNumber> a serial's record, any branch */
    public function lookup(string $query): Collection
    {
        $query = strtoupper(trim($query));
        if (mb_strlen($query) < 4) {
            return collect();
        }

        return SerialNumber::withoutGlobalScopes()->with(['menuItem:id,name', 'branch:id,name', 'orderItem.order' => fn ($q) => $q->withoutGlobalScopes()->with('customer:id,name,phone')])
            ->where('serial', 'like', '%'.addcslashes($query, '%_\\').'%')->orderBy('serial')->limit(20)->get();
    }
}
