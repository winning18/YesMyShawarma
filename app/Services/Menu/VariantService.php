<?php

namespace App\Services\Menu;

use App\Models\MenuItem;
use App\Models\ProductPack;
use App\Services\Modules\ModuleService;
use App\Support\Money;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Variants (owner-approved 2026-11-28; plan step R7; the `variants` module,
 * shops and pharmacies). A product that comes in sizes or colours is a
 * parent with its options; each combination is its own product row (a
 * variant) with its own SKU, barcode, price and stock, so the till, stock,
 * purchase orders, returns and reports treat it as any product. The parent
 * isn't sold itself.
 *
 * - Setting the options makes a variant for every new combination (named
 *   "Shirt — M / Black", the parent's price, category and details); a
 *   combination no longer offered is switched off, never deleted, so its
 *   sales and stock history stay.
 * - New variants are on sale at every branch the parent is.
 */
class VariantService
{
    public function __construct(private readonly ProductCatalogService $products) {}

    public function enabled(): bool
    {
        return app(ModuleService::class)->enabled(ModuleService::VARIANTS);
    }

    /**
     * @param  array<string, list<string>>  $attributes  e.g. ['Size' => ['S', 'M'], 'Colour' => ['Black']]
     * @return int how many variants were made
     */
    public function setOptions(MenuItem $parent, array $attributes): int
    {
        if ($parent->parent_id) {
            throw ValidationException::withMessages(['variant_attributes' => __('This is already a variant of :name; set the options on :name.', ['name' => $parent->parent?->name])]);
        }

        if (count(array_filter($attributes, fn ($v) => trim(is_array($v) ? implode('', $v) : (string) $v) !== '')) > 3) {
            throw ValidationException::withMessages(['variant_attributes' => __('Up to 3 options (e.g. Size, Colour, Style). Remove one.')]);
        }
        $attributes = $this->clean($attributes);
        if ($attributes === []) {
            throw ValidationException::withMessages(['variant_attributes' => __('Give at least one option with its choices, e.g. Size: S, M, L.')]);
        }
        $combinations = $this->combinations($attributes);
        if (count($combinations) > 200) {
            throw ValidationException::withMessages(['variant_attributes' => __('That makes :count variants; the most is 200. Use fewer choices.', ['count' => count($combinations)])]);
        }

        return DB::transaction(function () use ($parent, $attributes, $combinations) {
            $parent->update(['variant_attributes' => $attributes]);
            $existing = $parent->variants()->get();
            $branches = $parent->branches()->pluck('branches.id');
            $made = 0;

            foreach ($combinations as $values) {
                $match = $existing->first(fn (MenuItem $v) => $this->sameValues($v->variant_values ?? [], $values));
                if ($match) {
                    $match->is_active || $match->update(['is_active' => true]);

                    continue;
                }

                $variant = MenuItem::create([
                    'category_id' => $parent->category_id,
                    'parent_id' => $parent->id,
                    'name' => $parent->name.' — '.implode(' / ', $values),
                    'slug' => $this->uniqueSlug($parent->slug.'-'.implode('-', $values)),
                    'description' => $parent->description,
                    'base_price' => $parent->base_price,
                    'unit_name' => $parent->unit_name,
                    'cost_price' => $parent->cost_price,
                    'generic_name' => $parent->generic_name,
                    'strength' => $parent->strength,
                    'dosage_form' => $parent->dosage_form,
                    'fda_number' => $parent->fda_number,
                    'medicine_class' => $parent->medicine_class,
                    'has_expiry' => (bool) $parent->has_expiry,
                    'variant_values' => $values,
                    'is_active' => true,
                ]);
                $variant->branches()->attach($branches, ['is_available' => true]);
                $this->products->assignSku($variant);
                $made++;
            }

            // Combinations no longer offered: switched off, history kept.
            foreach ($existing as $variant) {
                if (! collect($combinations)->contains(fn ($values) => $this->sameValues($variant->variant_values ?? [], $values))) {
                    $variant->update(['is_active' => false]);
                }
            }

            return $made;
        });
    }

    /**
     * A variant's own price, barcode, SKU and whether it's sold.
     *
     * @param  array{price: string|float|int, barcode?: ?string, sku?: ?string, is_active?: bool}  $input  price in cedis
     */
    public function updateVariant(MenuItem $variant, array $input): MenuItem
    {
        $fields = $this->products->productFields(['sku' => $input['sku'] ?? null, 'barcode' => $input['barcode'] ?? null, 'unit_name' => $variant->unit_name, 'cost_price' => $variant->cost_price === null ? null : $variant->cost_price / 100], $variant, 'variant.');
        $variant->update([
            'sku' => $fields['sku'] ?? $variant->sku,
            'barcode' => $fields['barcode'],
            'base_price' => Money::toPesewas($input['price']),
            'is_active' => (bool) ($input['is_active'] ?? true),
        ]);
        $this->products->assignSku($variant);

        return $variant;
    }

    /**
     * Every variant row of a parent saved at once (owner, 2026-11-30): price,
     * cost, barcode, SKU, on sale. Checked first; with any mistake nothing is
     * saved, and each error is keyed variants.<id>.<field>.
     *
     * @param  array<int|string, array{price?: mixed, cost_price?: mixed, barcode?: ?string, sku?: ?string, is_active?: mixed}>  $rows  variant id => values, cedis
     * @return int how many were saved
     */
    public function updateVariants(MenuItem $parent, array $rows): int
    {
        $variants = $parent->variants()->get()->keyBy('id');
        $errors = [];
        $skus = [];
        $barcodes = [];
        $ids = array_map('intval', array_keys($rows));
        $clean = [];

        foreach ($rows as $id => $row) {
            $variant = $variants[(int) $id] ?? null;
            if (! $variant) {
                continue;
            }
            $label = $variant->variantLabel();
            $price = trim((string) ($row['price'] ?? ''));
            $cost = trim((string) ($row['cost_price'] ?? ''));
            $barcode = $this->products->clean($row['barcode'] ?? null);
            $sku = $this->products->clean($row['sku'] ?? null);

            if (! is_numeric($price) || (float) $price < 0.01) {
                $errors["variants.$id.price"] = __(':variant: enter its price in cedis, more than 0, e.g. 120.00.', ['variant' => $label]);
            }
            if ($cost !== '' && (! is_numeric($cost) || (float) $cost < 0)) {
                $errors["variants.$id.cost_price"] = __(':variant: the cost must be an amount in cedis, e.g. 80.00, or left blank.', ['variant' => $label]);
            }
            if ($sku !== null) {
                if (mb_strlen($sku) > 64) {
                    $errors["variants.$id.sku"] = __(':variant: the SKU is longer than 64 characters. Shorten it.', ['variant' => $label]);
                } elseif (isset($skus[$sku]) || MenuItem::withTrashed()->where('sku', $sku)->whereNotIn('id', $ids)->exists()) {
                    $errors["variants.$id.sku"] = __('The product code :sku is already used by another product. Use a different code, or leave it blank to have one made.', ['sku' => $sku]);
                }
                $skus[$sku] = true;
            }
            if ($barcode !== null) {
                if (! preg_match('/^[0-9A-Za-z-]{1,64}$/', $barcode)) {
                    $errors["variants.$id.barcode"] = __(':variant: a barcode is letters, digits and dashes only. Scan it again or type it as printed.', ['variant' => $label]);
                } elseif (isset($barcodes[$barcode]) || MenuItem::withTrashed()->where('barcode', $barcode)->whereNotIn('id', $ids)->exists() || ProductPack::where('barcode', $barcode)->exists()) {
                    $errors["variants.$id.barcode"] = __('The barcode :barcode is already on another product or pack. Check the number, or remove it from the other one first.', ['barcode' => $barcode]);
                }
                $barcodes[$barcode] = true;
            }
            $clean[] = [$variant, [
                'base_price' => is_numeric($price) ? Money::toPesewas($price) : 0,
                'cost_price' => $cost === '' || ! is_numeric($cost) ? null : Money::toPesewas($cost),
                'barcode' => $barcode,
                'sku' => $sku,
                'is_active' => filter_var($row['is_active'] ?? false, FILTER_VALIDATE_BOOLEAN),
            ]];
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return DB::transaction(function () use ($clean) {
            // Codes may swap between rows: clear them first.
            foreach ($clean as [$variant]) {
                $variant->update(['barcode' => null, 'sku' => '~'.$variant->id]);
            }
            foreach ($clean as [$variant, $values]) {
                $variant->update([...$values, 'sku' => $values['sku'] ?? null]);
                $this->products->assignSku($variant);
            }

            return count($clean);
        });
    }

    /**
     * The parent's price changed (owner, 2026-11-30): its variants still at
     * the old price follow; one priced on purpose keeps its price.
     *
     * @return int how many followed
     */
    public function followParentPrice(MenuItem $parent, int $oldPrice, int $newPrice): int
    {
        if ($oldPrice === $newPrice) {
            return 0;
        }

        return $parent->variants()->where('base_price', $oldPrice)->update(['base_price' => $newPrice]);
    }

    /** A parent with variants can't go on a sale itself: a size or colour is chosen. */
    public function assertSellable(MenuItem $product): void
    {
        if ($product->hasVariants() && $product->variants()->exists()) {
            throw ValidationException::withMessages(['menu_item_id' => __('Choose which :name: its size or colour.', ['name' => $product->name])]);
        }
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @return array<string, list<string>>
     */
    public function clean(array $attributes): array
    {
        $clean = [];
        foreach ($attributes as $name => $values) {
            $name = trim((string) $name);
            $values = is_array($values) ? $values : explode(',', (string) $values);
            $values = array_values(array_unique(array_filter(array_map(fn ($v) => trim((string) $v), $values), fn ($v) => $v !== '')));
            if ($name !== '' && $values !== []) {
                $clean[Str::limit($name, 30, '')] = array_map(fn ($v) => Str::limit($v, 30, ''), $values);
            }
        }

        return array_slice($clean, 0, 3, true);
    }

    /**
     * @param  array<string, list<string>>  $attributes
     * @return list<array<string, string>>
     */
    private function combinations(array $attributes): array
    {
        $result = [[]];
        foreach ($attributes as $name => $values) {
            $next = [];
            foreach ($result as $partial) {
                foreach ($values as $value) {
                    $next[] = [...$partial, $name => $value];
                }
            }
            $result = $next;
        }

        return $result;
    }

    /** @param  array<string, string>  $a  @param  array<string, string>  $b */
    private function sameValues(array $a, array $b): bool
    {
        ksort($a);
        ksort($b);

        return array_map('mb_strtolower', $a) === array_map('mb_strtolower', $b);
    }

    private function uniqueSlug(string $base): string
    {
        $base = Str::slug($base) ?: 'variant';
        $slug = $base;
        for ($n = 2; MenuItem::withTrashed()->where('slug', $slug)->exists(); $n++) {
            $slug = "{$base}-{$n}";
        }

        return $slug;
    }
}
