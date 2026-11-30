<?php

namespace App\Services\Menu;

use App\Models\MenuItem;
use App\Services\Settings\SettingsService;

/**
 * Warnings on a pack's price (owner, 2026-11-30). They never stop a save:
 * some shops price a box above singles, or below cost to clear stock.
 *
 * - The pack costs more than its units bought one at a time.
 * - The pack is priced below what it costs.
 * - The pack is more than the business's set % cheaper than its units
 *   bought singly (setting `pack_discount_warning_percent`, default 30).
 */
class PackPriceCheck
{
    public const DEFAULT_PERCENT = 30;

    public function __construct(private readonly SettingsService $settings) {}

    public function percent(): int
    {
        return max(1, min(99, (int) $this->settings->get(SettingsService::PACK_DISCOUNT_WARNING_PERCENT, (string) self::DEFAULT_PERCENT)));
    }

    /**
     * @param  int  $price  pesewas
     * @param  int|null  $cost  pesewas
     * @return list<string>
     */
    public function warnings(MenuItem $product, string $name, int $units, int $price, ?int $cost): array
    {
        $warnings = [];
        $singles = $product->base_price * max(1, $units);

        if ($units > 1 && $price > $singles) {
            $warnings[] = __(':pack costs more than :units bought one at a time (GH₵:singles). Customers pay more for the pack.', ['pack' => $name, 'units' => $units, 'singles' => number_format($singles / 100, 2)]);
        } elseif ($units > 1 && $singles > 0 && ($singles - $price) * 100 > $singles * $this->percent()) {
            $warnings[] = __(':pack is :off% cheaper than :units bought one at a time (GH₵:singles). Check the price: the warning is set at :percent%.', [
                'pack' => $name, 'off' => (int) round(($singles - $price) * 100 / $singles), 'units' => $units, 'singles' => number_format($singles / 100, 2), 'percent' => $this->percent(),
            ]);
        }
        if ($cost !== null && $price < $cost) {
            $warnings[] = __(':pack sells below its cost (GH₵:cost): you lose GH₵:loss on each one.', ['pack' => $name, 'cost' => number_format($cost / 100, 2), 'loss' => number_format(($cost - $price) / 100, 2)]);
        }

        return $warnings;
    }
}
