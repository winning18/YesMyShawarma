<?php

namespace App\Services\Insurance;

use App\Models\Payer;
use App\Models\PayerPrice;

/**
 * A sale's lines at a scheme's prices (owner-approved 2026-11-28; plan step
 * R6). An item the scheme has a price for (for that pack, or the product)
 * is covered: it's charged at the scheme's price, and the scheme owes it
 * less the patient's co-pay (none on NHIS: owner, the NHIS price only). An
 * item with no scheme price, a free line, or a price changed at the till
 * isn't covered: the patient pays it as usual.
 */
class PayerPricingService
{
    /**
     * @param  list<array<string, mixed>>  $rows  priced lines (MenuPricingService)
     * @return array{0: list<array<string, mixed>>, 1: int, 2: int} rows, subtotal, what the scheme owes
     */
    public function apply(array $rows, Payer $payer): array
    {
        $prices = PayerPrice::where('payer_id', $payer->id)
            ->whereIn('menu_item_id', array_column($rows, 'menu_item_id'))
            ->get()
            ->keyBy(fn (PayerPrice $p) => $p->menu_item_id.':'.($p->product_pack_id ?? '-'));

        $subtotal = 0;
        $claim = 0;
        foreach ($rows as &$row) {
            $price = ($row['is_free'] ?? false) || ($row['list_price_snapshot'] ?? null) !== null
                ? null
                : $prices->get($row['menu_item_id'].':'.($row['product_pack_id'] ?? '-'));

            if ($price) {
                $row['unit_price_snapshot'] = $price->price;
                $row['line_total'] = $price->price * $row['quantity'];
                $row['claim_amount'] = (int) round($row['line_total'] * (100 - $payer->copay()) / 100);
                $row['payer_code'] = $price->code;
            } else {
                $row['claim_amount'] = 0;
                $row['payer_code'] = null;
            }
            $subtotal += $row['line_total'];
            $claim += $row['claim_amount'];
        }
        unset($row);

        return [$rows, $subtotal, $claim];
    }
}
