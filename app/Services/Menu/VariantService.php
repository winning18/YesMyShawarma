<?php

namespace App\Services\Menu;

use App\Models\MenuItem;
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
