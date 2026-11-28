<?php

namespace App\Services\Pos;

use App\Models\MenuItem;
use App\Services\Modules\ModuleService;
use App\Services\Settings\SettingsService;

/**
 * Scale barcode labels (owner-approved 2026-11-28; plan step R8; the
 * weighed_items module): the usual in-store EAN-13 a label scale prints,
 *
 *     2X PPPPP VVVVV C   e.g. 20 01234 00750 x
 *
 * a two-digit in-store prefix (20 to 29), the product's 5-digit scale
 * code (PLU), 5 digits of value and the check digit. The value is the weight in grams, or the price in
 * pesewas, as the owner sets (setting `scale_label_mode`, weight unless
 * set: it's the most common).
 */
class ScaleLabelService
{
    public const SETTING = 'scale_label_mode';

    public const WEIGHT = 'weight';

    public const PRICE = 'price';

    public function mode(): string
    {
        return app(SettingsService::class)->get(self::SETTING) === self::PRICE ? self::PRICE : self::WEIGHT;
    }

    /**
     * What a scanned code means, if it's a scale label for one of our
     * weighed products.
     *
     * @return array{item: MenuItem, grams: int}|null
     */
    public function read(string $code): ?array
    {
        $code = trim($code);
        if (! app(ModuleService::class)->enabled(ModuleService::WEIGHED_ITEMS) || ! preg_match('/^2\d{12}$/', $code) || ! $this->checkDigitOk($code)) {
            return null;
        }

        $plu = substr($code, 2, 5);
        $value = (int) substr($code, 7, 5);
        $item = MenuItem::where('sold_by_weight', true)->whereIn('scale_code', [$plu, ltrim($plu, '0')])->first();
        if (! $item || $value <= 0) {
            return null;
        }

        $grams = $this->mode() === self::PRICE
            ? (int) round($value * 1000 / max(1, $item->base_price))
            : $value;

        return ['item' => $item, 'grams' => max(1, $grams)];
    }

    private function checkDigitOk(string $ean): bool
    {
        $sum = 0;
        foreach (str_split(substr($ean, 0, 12)) as $i => $digit) {
            $sum += (int) $digit * ($i % 2 === 0 ? 1 : 3);
        }

        return (10 - $sum % 10) % 10 === (int) $ean[12];
    }
}
