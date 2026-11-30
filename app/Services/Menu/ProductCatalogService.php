<?php

namespace App\Services\Menu;

use App\Models\Branch;
use App\Models\MenuItem;
use App\Models\ProductPack;
use App\Services\Modules\ModuleService;
use App\Services\Settings\BusinessType;
use App\Support\Money;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Products for pharmacies and shops (owner-approved 2026-11-27; plan step
 * R2). A product is a menu item with:
 * - a SKU (product code): optional; left blank, it's made from the item's
 *   id (P-00042), so every product has a code for imports and reports;
 * - a barcode, the unit it's sold in ("tablet", "piece") and its cost;
 * - pack sizes (ProductPack), each with its own price and barcode.
 *
 * A barcode is unique across every product and pack, so a scan finds one
 * thing (findByCode()). Amounts come in cedis and are stored as pesewas.
 */
class ProductCatalogService
{
    public const SKU_PREFIX = 'P-';

    /**
     * The product fields from a form or an import row (cedis in, pesewas
     * out), checked against every other product and pack.
     *
     * @param  array{sku?: ?string, barcode?: ?string, unit_name?: ?string, cost_price?: string|float|int|null}  $input
     * @return array{sku: ?string, barcode: ?string, unit_name: ?string, cost_price: ?int}
     */
    public function productFields(array $input, ?MenuItem $item = null, string $field = ''): array
    {
        $sku = $this->clean($input['sku'] ?? null);
        $barcode = $this->clean($input['barcode'] ?? null);

        if ($sku !== null && MenuItem::withTrashed()->where('sku', $sku)->when($item, fn ($q) => $q->whereKeyNot($item->id))->exists()) {
            throw ValidationException::withMessages([$field.'sku' => __('The product code :sku is already used by another product. Use a different code, or leave it blank to have one made.', ['sku' => $sku])]);
        }

        if ($barcode !== null && $this->barcodeTaken($barcode, ignoreItemId: $item?->id)) {
            throw ValidationException::withMessages([$field.'barcode' => __('The barcode :barcode is already on another product or pack. Check the number, or remove it from the other one first.', ['barcode' => $barcode])]);
        }

        $cost = $input['cost_price'] ?? null;

        $fields = [
            'sku' => $sku,
            'barcode' => $barcode,
            'unit_name' => $this->clean($input['unit_name'] ?? null),
            'cost_price' => $cost === null || $cost === '' ? null : Money::toPesewas($cost),
        ];

        // Weighed items (R8): price per kg, and the scale's code for the product.
        if (app(ModuleService::class)->enabled(ModuleService::WEIGHED_ITEMS)) {
            $scaleCode = $this->clean(isset($input['scale_code']) ? ltrim((string) $input['scale_code'], '0') : null);
            if ($scaleCode !== null && MenuItem::withTrashed()->where('scale_code', $scaleCode)->when($item, fn ($q) => $q->whereKeyNot($item->id))->exists()) {
                throw ValidationException::withMessages([$field.'scale_code' => __('Scale code :code is already on another product. Each product needs its own code on the scale.', ['code' => $scaleCode])]);
            }
            $fields['sold_by_weight'] = (bool) ($input['sold_by_weight'] ?? false);
            $fields['scale_code'] = $fields['sold_by_weight'] ? $scaleCode : null;
            if ($fields['sold_by_weight']) {
                $fields['unit_name'] = 'kg';
            }
        }

        // Serial numbers and warranty (R9).
        if (app(ModuleService::class)->enabled(ModuleService::SERIALS)) {
            $fields['tracks_serials'] = (bool) ($input['tracks_serials'] ?? false);
            $months = $input['warranty_months'] ?? null;
            $fields['warranty_months'] = $months === null || $months === '' ? null : (int) $months;
        }

        // A pharmacy's medicine details (R5).
        if (app(BusinessType::class)->current() === BusinessType::PHARMACY) {
            foreach (['generic_name', 'strength', 'dosage_form', 'fda_number', 'medicine_class'] as $field) {
                $fields[$field] = $this->clean($input[$field] ?? null);
            }
        }

        // Expiry dates (2026-11-30): a medicine always has them.
        if (array_key_exists('has_expiry', $input) || ($fields['medicine_class'] ?? null) !== null) {
            $fields['has_expiry'] = (bool) ($input['has_expiry'] ?? false) || ($fields['medicine_class'] ?? null) !== null;
        }

        return $fields;
    }

    /** A product saved without a code gets one made from its id. */
    public function assignSku(MenuItem $item): void
    {
        if ($item->sku !== null) {
            return;
        }

        $sku = self::SKU_PREFIX.str_pad((string) $item->id, 5, '0', STR_PAD_LEFT);
        // Someone may already have typed that code on another product.
        for ($n = 2; MenuItem::withTrashed()->where('sku', $sku)->exists(); $n++) {
            $sku = self::SKU_PREFIX.str_pad((string) $item->id, 5, '0', STR_PAD_LEFT).'-'.$n;
        }

        $item->forceFill(['sku' => $sku])->save();
    }

    /**
     * @param  array{name: string, units: int|string, price: string|float|int, cost_price?: string|float|int|null, barcode?: ?string, sort_order?: int|string|null}  $input  cedis
     */
    public function savePack(MenuItem $item, array $input, ?ProductPack $pack = null): ProductPack
    {
        $name = trim($input['name']);
        $barcode = $this->clean($input['barcode'] ?? null);

        if ($item->packs()->where('name', $name)->when($pack, fn ($q) => $q->whereKeyNot($pack->id))->exists()) {
            throw ValidationException::withMessages(['pack_name' => __(':product already has a pack called :name. Give this one a different name.', ['product' => $item->name, 'name' => $name])]);
        }

        if ($barcode !== null && $this->barcodeTaken($barcode, ignorePackId: $pack?->id)) {
            throw ValidationException::withMessages(['pack_barcode' => __('The barcode :barcode is already on another product or pack. Check the number, or remove it from the other one first.', ['barcode' => $barcode])]);
        }

        $cost = $input['cost_price'] ?? null;
        $values = [
            'name' => $name,
            'units' => (int) $input['units'],
            'price' => Money::toPesewas($input['price']),
            'cost_price' => $cost === null || $cost === '' ? null : Money::toPesewas($cost),
            'barcode' => $barcode,
            'sort_order' => (int) ($input['sort_order'] ?? 0),
        ];

        if ($pack) {
            $pack->update($values);

            return $pack;
        }

        return $item->packs()->create($values);
    }

    /**
     * Every pack of a product saved at once (owner, 2026-11-30): existing
     * rows by id, new rows without; a new row left empty is skipped. Every
     * row is checked first; with any mistake nothing is saved, and each
     * error is keyed packs.<row>.<field>.
     *
     * @param  list<array{id?: int|string|null, name?: ?string, units?: mixed, price?: mixed, cost_price?: mixed, barcode?: ?string}>  $rows  cedis
     * @return list<ProductPack> the packs saved
     */
    public function savePacks(MenuItem $item, array $rows): array
    {
        $existing = $item->packs()->get()->keyBy('id');
        $errors = [];
        $names = [];
        $barcodes = [];
        $clean = [];
        // Packs on this form are all rewritten, so their own barcodes may move between rows.
        $resubmitted = collect($rows)->pluck('id')->filter(fn ($id) => $id !== null && $id !== '')->map(fn ($id) => (int) $id)->all();

        foreach ($rows as $i => $row) {
            $id = isset($row['id']) && $row['id'] !== '' ? (int) $row['id'] : null;
            $name = trim((string) ($row['name'] ?? ''));
            $units = trim((string) ($row['units'] ?? ''));
            $price = trim((string) ($row['price'] ?? ''));
            $cost = trim((string) ($row['cost_price'] ?? ''));
            $online = array_key_exists('online_price', $row) ? trim((string) $row['online_price']) : null;
            $barcode = $this->clean($row['barcode'] ?? null);
            if ($id === null && $name === '' && $units === '' && $price === '' && $cost === '' && $barcode === null && ($online ?? '') === '') {
                continue;
            }
            $pack = $id !== null ? ($existing[$id] ?? null) : null;
            if ($id !== null && ! $pack) {
                continue; // Removed meanwhile.
            }
            $label = $name !== '' ? $name : __('row :n', ['n' => $i + 1]);

            if ($name === '') {
                $errors["packs.$i.name"] = __('Pack :n: give it a name, e.g. Strip of 10.', ['n' => $i + 1]);
            } elseif (mb_strlen($name) > 60) {
                $errors["packs.$i.name"] = __(':pack: the name is longer than 60 characters. Shorten it.', ['pack' => $label]);
            } elseif (isset($names[mb_strtolower($name)])) {
                $errors["packs.$i.name"] = __('Two packs are called :pack. Give each a different name.', ['pack' => $name]);
            }
            $names[mb_strtolower($name)] = true;
            if (! ctype_digit($units) || (int) $units < 1 || (int) $units > 100000) {
                $errors["packs.$i.units"] = __(':pack: enter how many units are in it, a whole number of 1 or more, e.g. 10.', ['pack' => $label]);
            }
            if (! is_numeric($price) || (float) $price < 0.01) {
                $errors["packs.$i.price"] = __(':pack: enter its price in cedis, more than 0, e.g. 45.00.', ['pack' => $label]);
            }
            if ($online !== null && $online !== '' && (! is_numeric($online) || (float) $online < 0.01)) {
                $errors["packs.$i.online_price"] = __(':pack: the online price must be an amount in cedis, e.g. 48.00, or left blank to match the shop.', ['pack' => $label]);
            }
            if ($cost !== '' && (! is_numeric($cost) || (float) $cost < 0)) {
                $errors["packs.$i.cost_price"] = __(':pack: the cost must be an amount in cedis, e.g. 30.00, or left blank.', ['pack' => $label]);
            }
            if ($barcode !== null) {
                if (! preg_match('/^[0-9A-Za-z-]{1,64}$/', $barcode)) {
                    $errors["packs.$i.barcode"] = __(':pack: a barcode is letters, digits and dashes only. Scan it again or type it as printed.', ['pack' => $label]);
                } elseif (isset($barcodes[$barcode])
                    || MenuItem::withTrashed()->where('barcode', $barcode)->exists()
                    || ProductPack::where('barcode', $barcode)->whereNotIn('id', $resubmitted)->exists()) {
                    $errors["packs.$i.barcode"] = __('The barcode :barcode is already on another product or pack. Check the number, or remove it from the other one first.', ['barcode' => $barcode]);
                }
                $barcodes[$barcode] = true;
            }
            $clean[] = [$pack, ['name' => $name, 'units' => $units, 'price' => $price, 'cost_price' => $cost === '' ? null : $cost, 'barcode' => $barcode, 'sort_order' => $pack?->sort_order ?? 0, 'online_price' => $online]];
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return DB::transaction(function () use ($item, $clean) {
            // Names and barcodes may swap between rows: clear them first so no row trips another's.
            $ids = collect($clean)->map(fn ($c) => $c[0]?->id)->filter()->all();
            ProductPack::whereIn('id', $ids)->each(fn (ProductPack $p) => $p->update(['name' => '~'.$p->id, 'barcode' => null]));

            return collect($clean)->map(function (array $c) use ($item) {
                [$pack, $values] = $c;
                $online = $values['online_price'];
                unset($values['online_price']);
                $values = [...$values, 'units' => (int) $values['units'], 'price' => Money::toPesewas($values['price']), 'cost_price' => $values['cost_price'] === null ? null : Money::toPesewas($values['cost_price'])];
                // The online price only when the form had the box (Website module on).
                if ($online !== null) {
                    $values['online_price'] = $online === '' ? null : Money::toPesewas($online);
                }

                return $pack ? tap($pack->refresh())->update($values) : $item->packs()->create($values);
            })->all();
        });
    }

    public function removePack(ProductPack $pack): void
    {
        $pack->delete();
    }

    public function barcodeTaken(string $barcode, ?int $ignoreItemId = null, ?int $ignorePackId = null): bool
    {
        return MenuItem::withTrashed()->where('barcode', $barcode)->when($ignoreItemId, fn ($q) => $q->whereKeyNot($ignoreItemId))->exists()
            || ProductPack::where('barcode', $barcode)->when($ignorePackId, fn ($q) => $q->whereKeyNot($ignorePackId))->exists();
    }

    /**
     * What a scanned or typed code is: a product (by barcode or SKU) or one
     * of its packs (by barcode). For the scan-first POS (R3).
     *
     * @return array{item: MenuItem, pack: ?ProductPack}|null
     */
    public function findByCode(string $code): ?array
    {
        $code = trim($code);
        if ($code === '') {
            return null;
        }

        if ($item = MenuItem::where('barcode', $code)->orWhere('sku', $code)->first()) {
            return ['item' => $item, 'pack' => null];
        }

        $pack = ProductPack::with('menuItem')->where('barcode', $code)->first();

        return $pack && $pack->menuItem ? ['item' => $pack->menuItem, 'pack' => $pack] : null;
    }

    /**
     * The Products list (R2): search by name, product code or barcode
     * (a pack's too), optionally one category, 50 a page, with this
     * branch's availability.
     *
     * @return LengthAwarePaginator<int, MenuItem>
     */
    public function search(Branch $branch, ?string $query = null, ?int $categoryId = null): LengthAwarePaginator
    {
        $query = trim((string) $query);

        return MenuItem::query()
            ->with(['category', 'branches' => fn ($q) => $q->where('branches.id', $branch->id)])
            ->withCount(['packs', 'variants'])
            // Variants sit under their parent, unless searched for (R7).
            ->when($query === '', fn ($q) => $q->whereNull('parent_id'))
            ->when($categoryId, fn ($q) => $q->where('category_id', $categoryId))
            ->when($query !== '', fn ($q) => $q->where(fn ($q) => $q
                ->where('name', 'like', '%'.addcslashes($query, '%_\\').'%')
                ->orWhere('sku', $query)
                ->orWhere('barcode', $query)
                ->orWhereHas('packs', fn ($q) => $q->where('barcode', $query))))
            ->orderBy('name')
            ->paginate(50)
            ->withQueryString();
    }

    public function clean(?string $value): ?string
    {
        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }
}
