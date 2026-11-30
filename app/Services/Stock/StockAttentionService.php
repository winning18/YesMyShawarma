<?php

namespace App\Services\Stock;

use App\Models\Branch;
use App\Models\StockItem;
use App\Services\Modules\ModuleService;
use App\Services\Settings\BusinessType;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * What needs doing about stock right now, per branch (owner, 2026-11-30):
 * the dashboard's Stock alerts panel. Low stock is anything below its
 * low-stock level (a level of 0 never warns): a restaurant's ingredients
 * with the Stock module, a pharmacy's or shop's products. Expired and
 * soon-to-expire batches are a pharmacy's or shop's only (BatchService).
 */
class StockAttentionService
{
    /** How many low-stock lines each branch's card names; the rest are counted. */
    public const NAMED = 5;

    public function __construct(
        private readonly BusinessType $type,
        private readonly ModuleService $modules,
        private readonly BatchService $batches,
    ) {}

    /** Whether this business has stock to watch at all. */
    public function applies(): bool
    {
        return ! $this->type->isRestaurant() || $this->modules->enabled(ModuleService::STOCK);
    }

    /**
     * @param  Collection<int, Branch>  $branches
     * @return Collection<int, array{branch: Branch, low: Collection<int, StockItem>, lowCount: int, expired: int, expiring: int}> branches with something to do
     */
    public function forBranches(Collection $branches): Collection
    {
        if (! $this->applies() || $branches->isEmpty()) {
            return collect();
        }

        $retail = ! $this->type->isRestaurant();
        $low = StockItem::withoutGlobalScopes()
            ->whereIn('branch_id', $branches->pluck('id'))
            ->where('low_stock_threshold', '>', 0)
            ->whereColumn('quantity', '<', 'low_stock_threshold')
            // A pharmacy's or shop's products still sold (a variant family's parent never is); a restaurant's ingredients.
            ->when($retail,
                fn ($q) => $q->whereHas('menuItem', fn ($m) => $m->where('is_active', true)->whereDoesntHave('variants')),
                fn ($q) => $q->whereNull('menu_item_id'))
            ->orderByRaw('quantity / low_stock_threshold')->orderBy('name')
            ->get()->groupBy('branch_id');

        $today = Carbon::now('Africa/Accra')->startOfDay();

        return $branches->map(function (Branch $branch) use ($low, $retail, $today) {
            $items = $low->get($branch->id, collect());
            $due = $retail ? $this->batches->expiring($branch->id) : collect();
            $expired = $due->filter(fn ($b) => $b->expiry_date->lt($today))->count();

            return [
                'branch' => $branch,
                'low' => $items->take(self::NAMED)->values(),
                'lowCount' => $items->count(),
                'expired' => $expired,
                'expiring' => $due->count() - $expired,
            ];
        })->filter(fn ($row) => $row['lowCount'] + $row['expired'] + $row['expiring'] > 0)->values();
    }

    public function warningDays(): int
    {
        return $this->batches->warningDays();
    }
}
