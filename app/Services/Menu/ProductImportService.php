<?php

namespace App\Services\Menu;

use App\Models\Branch;
use App\Models\Category;
use App\Models\MenuItem;
use App\Models\ProductPack;
use App\Models\User;
use App\Services\Branches\BranchContext;
use App\Services\Settings\BusinessType;
use App\Services\Stock\ProductStockService;
use App\Support\Money;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use OpenSpout\Reader\CSV\Reader as CsvReader;
use OpenSpout\Reader\XLSX\Reader as XlsxReader;
use RuntimeException;

/**
 * A pharmacy's or shop's product list from a spreadsheet (owner-approved
 * 2026-11-27; plan step R2): CSV or Excel (.xlsx), one product per row,
 * from the Products page or `expresspos:import-products` at onboarding.
 *
 * - Every row is checked first; with any error nothing is saved, and each
 *   error says its row, what's wrong and how to fix it.
 * - A row whose SKU is already a product updates it (so the same file can
 *   be imported again after changes); a removed product with that SKU comes
 *   back. Without a SKU, a matching barcode does the same; otherwise it's a
 *   new product, given a SKU (ProductCatalogService::assignSku()).
 * - Categories are found by name, or created.
 * - Pack columns add a pack size; more packs for the same product go on
 *   further rows with the same SKU and only the pack columns filled. A pack
 *   whose name the product already has is updated.
 * - New products are on sale at every branch, as when added by hand.
 * - Branches (owner, 2026-11-30): names, comma-separated, of the branches
 *   that sell it; the rest have it switched off. Blank: every branch for a
 *   new product, no change for one already there.
 * - Low-stock level and Has expiry date (owner, 2026-11-30) are optional:
 *   a level is set at every branch; blank leaves a product as it is (a new
 *   one never warns, has no expiry). A medicine always has an expiry date.
 */
class ProductImportService
{
    public const MAX_ROWS = 10000;

    /** Accepted headings (lower case, spaces or underscores) => field. */
    private const HEADINGS = [
        'name' => 'name', 'product' => 'name', 'product name' => 'name',
        'category' => 'category',
        'price' => 'price', 'selling price' => 'price',
        'sku' => 'sku', 'code' => 'sku', 'product code' => 'sku',
        'barcode' => 'barcode',
        'unit' => 'unit_name',
        'cost' => 'cost_price', 'cost price' => 'cost_price',
        'description' => 'description',
        'pack name' => 'pack_name', 'pack' => 'pack_name',
        'pack units' => 'pack_units', 'units in pack' => 'pack_units',
        'pack price' => 'pack_price',
        'pack cost' => 'pack_cost_price', 'pack cost price' => 'pack_cost_price',
        'pack barcode' => 'pack_barcode',
        // Medicines (pharmacies, R5).
        'generic name' => 'generic_name', 'generic' => 'generic_name',
        'strength' => 'strength',
        'form' => 'dosage_form', 'dosage form' => 'dosage_form',
        'fda number' => 'fda_number', 'fda no' => 'fda_number', 'fda registration' => 'fda_number',
        'class' => 'medicine_class', 'medicine class' => 'medicine_class',
        // Variants (R7): the parent's SKU, and the variant's values.
        'variant of' => 'variant_of', 'parent sku' => 'variant_of',
        'size' => 'opt_Size', 'colour' => 'opt_Colour', 'color' => 'opt_Colour', 'style' => 'opt_Style',
        // Stock (2026-11-30).
        'low-stock level' => 'low_stock', 'low stock level' => 'low_stock', 'low stock' => 'low_stock', 'low-stock' => 'low_stock',
        'reorder level' => 'low_stock', 'warn below' => 'low_stock',
        'has expiry date' => 'has_expiry', 'has expiry' => 'has_expiry',
        // Where it's sold (2026-11-30): branch names, comma-separated.
        'branches' => 'branches', 'branch' => 'branches', 'sold at' => 'branches',
    ];

    /** What a Has expiry date column may say => yes or no. */
    private const YES_NO = [
        'yes' => true, 'y' => true, 'true' => true, '1' => true,
        'no' => false, 'n' => false, 'false' => false, '0' => false,
    ];

    /** What a Class column may say => medicine_class. */
    private const CLASS_WORDS = [
        'otc' => 'otc', 'over the counter' => 'otc',
        'pharmacy' => 'pharmacy', 'pharmacy medicine' => 'pharmacy', 'p' => 'pharmacy',
        'pom' => 'pom', 'prescription' => 'pom', 'prescription only' => 'pom',
        'controlled' => 'controlled', 'controlled drug' => 'controlled',
    ];

    public const TEMPLATE_HEADINGS = ['Name', 'Category', 'Price', 'SKU', 'Barcode', 'Unit', 'Cost price', 'Description', 'Pack name', 'Pack units', 'Pack price', 'Pack cost price', 'Pack barcode', 'Low-stock level', 'Has expiry date', 'Branches'];

    public function __construct(
        private readonly ProductCatalogService $products,
        private readonly ProductStockService $stock,
        private readonly BranchContext $branches,
    ) {}

    /**
     * @return array{ok: true, created: int, updated: int, packs: int}|array{ok: false, errors: list<string>}
     */
    public function import(string $path, string $extension, ?User $by = null): array
    {
        $rows = $this->read($path, strtolower($extension));
        $errors = [];
        $products = $this->check($rows, $errors);

        if ($errors !== []) {
            return ['ok' => false, 'errors' => $errors];
        }

        $counts = ['created' => 0, 'updated' => 0, 'packs' => 0];

        // Who low-stock levels are set by: the person importing, else (at onboarding, from the console) an owner.
        $by ??= $this->branches->usersWithRole('owner', null)->first();
        if ($by === null && collect($products)->contains(fn ($p) => $p['low_stock'] !== null)) {
            throw new RuntimeException(__('Low-stock levels need an owner account to set them. Make the owner\'s account first, then import again.'));
        }

        DB::transaction(function () use ($products, &$counts, $by) {
            $branchIds = Branch::pluck('id');
            $categories = Category::all()->keyBy(fn (Category $c) => mb_strtolower($c->name));

            foreach ($products as $product) {
                $item = $product['existing'];
                $fields = [
                    'name' => $product['name'],
                    'base_price' => Money::toPesewas($product['price']),
                    'sku' => $product['sku'],
                    'barcode' => $product['barcode'],
                    'unit_name' => $product['unit_name'],
                    'cost_price' => $product['cost_price'] === null ? null : Money::toPesewas($product['cost_price']),
                ];
                if ($product['description'] !== null) {
                    $fields['description'] = $product['description'];
                }
                // A pharmacy's medicine details (R5); only what the file gives.
                if (app(BusinessType::class)->current() === BusinessType::PHARMACY) {
                    $fields = [...$fields, ...$product['medicine']];
                }

                // Has expiry date: only what the file says; a medicine always has one.
                if ($product['has_expiry'] !== null) {
                    $fields['has_expiry'] = $product['has_expiry'];
                }
                if (($fields['medicine_class'] ?? $item?->medicine_class) !== null) {
                    $fields['has_expiry'] = true;
                }

                if ($product['category'] !== null) {
                    $key = mb_strtolower($product['category']);
                    $categories[$key] ??= Category::create(['name' => $product['category'], 'slug' => $this->uniqueSlug(Category::class, $product['category']), 'is_active' => true]);
                    $fields['category_id'] = $categories[$key]->id;
                }

                if ($item) {
                    if ($item->trashed()) {
                        $item->restore();
                    }
                    // A blank SKU on an update keeps the product's own code.
                    $fields['sku'] ??= $item->sku;
                    $item->update($fields);
                    // Branches given: exactly those sell it.
                    if ($product['branch_ids'] !== null) {
                        $item->branches()->syncWithoutDetaching($branchIds->mapWithKeys(fn (int $id) => [$id => ['is_available' => in_array($id, $product['branch_ids'], true)]])->all());
                    }
                    $counts['updated']++;
                } else {
                    $item = MenuItem::create([...$fields, 'slug' => $this->uniqueSlug(MenuItem::class, $product['name']), 'is_active' => true]);
                    $item->branches()->attach($branchIds->mapWithKeys(fn (int $id) => [$id => ['is_available' => $product['branch_ids'] === null || in_array($id, $product['branch_ids'], true)]])->all());
                    $counts['created']++;
                }
                $this->products->assignSku($item);

                // A variant (R7): under its parent, whose options gain its values.
                if ($product['variant_of'] !== null) {
                    $parent = MenuItem::where('sku', $product['variant_of'])->whereNull('parent_id')->firstOrFail();
                    $item->update(['parent_id' => $parent->id, 'variant_values' => $product['variant_values']]);
                    $options = $parent->variant_attributes ?? [];
                    foreach ($product['variant_values'] as $name => $value) {
                        $options[$name] = array_values(array_unique([...($options[$name] ?? []), $value]));
                    }
                    $parent->update(['variant_attributes' => $options]);
                    // A variant of a product with an expiry date has one too, unless the row says.
                    if ($product['has_expiry'] === null && $parent->has_expiry && ! $item->has_expiry) {
                        $item->update(['has_expiry' => true]);
                    }
                }

                if ($product['low_stock'] !== null) {
                    $this->stock->setLevelEverywhere($item, $product['low_stock'], $by);
                }

                foreach ($product['packs'] as $pack) {
                    $existing = $item->packs()->where('name', $pack['name'])->first();
                    $this->products->savePack($item, $pack, $existing);
                    $counts['packs']++;
                }
            }
        });

        return ['ok' => true, ...$counts];
    }

    /**
     * @return list<array{row: int, values: array<string, ?string>}>
     */
    private function read(string $path, string $extension): array
    {
        $reader = match ($extension) {
            'csv', 'txt' => new CsvReader,
            'xlsx' => new XlsxReader,
            default => throw new RuntimeException(__('The file must be a CSV or an Excel (.xlsx) file. In Excel or Google Sheets, save or download it as one of those.')),
        };

        try {
            $reader->open($path);
        } catch (\Throwable) {
            throw new RuntimeException(__('The file couldn\'t be opened. Save it again as CSV or Excel (.xlsx) and upload that.'));
        }

        $fields = null;
        $rows = [];
        foreach ($reader->getSheetIterator() as $sheet) {
            $number = 0;
            foreach ($sheet->getRowIterator() as $row) {
                $number++;
                $cells = array_map(fn ($cell) => $cell instanceof \DateTimeInterface ? $cell->format('Y-m-d') : trim((string) $cell), $row->toArray());

                if ($fields === null) {
                    $fields = $this->fields($cells);

                    continue;
                }
                if (implode('', $cells) === '') {
                    continue;
                }
                if (count($rows) >= self::MAX_ROWS) {
                    $reader->close();
                    throw new RuntimeException(__('The file has more than :max products. Split it into smaller files and import them one after another.', ['max' => number_format(self::MAX_ROWS)]));
                }

                $values = [];
                foreach ($fields as $i => $field) {
                    if ($field !== null) {
                        $values[$field] = ($cells[$i] ?? '') === '' ? null : $cells[$i];
                    }
                }
                $rows[] = ['row' => $number, 'values' => $values];
            }

            break; // The first sheet only.
        }
        $reader->close();

        if ($fields === null || ! in_array('name', $fields, true)) {
            throw new RuntimeException(__('The first row must be the headings, with at least Name, Category and Price. Download the template to see them.'));
        }

        return $rows;
    }

    /**
     * @param  list<string>  $headings
     * @return list<?string>
     */
    private function fields(array $headings): array
    {
        return array_map(fn (string $heading) => self::HEADINGS[str_replace('_', ' ', mb_strtolower(trim($heading, " \t\n\r\0\x0B\u{FEFF}")))] ?? null, $headings);
    }

    /**
     * Rows grouped into products, every error collected.
     *
     * @param  list<array{row: int, values: array<string, ?string>}>  $rows
     * @param  list<string>  $errors
     * @return list<array<string, mixed>>
     */
    private function check(array $rows, array &$errors): array
    {
        $products = [];
        $bySku = [];
        $barcodes = [];

        foreach ($rows as ['row' => $row, 'values' => $v]) {
            $fail = function (string $message) use ($row, &$errors) {
                $errors[] = __('Row :row: :message', ['row' => $row, 'message' => $message]);
            };
            $sku = $v['sku'] ?? null;
            $pack = $this->pack($v, $fail);
            $productColumns = array_filter(array_intersect_key($v, array_flip(['name', 'category', 'price', 'barcode', 'unit_name', 'cost_price', 'description', 'generic_name', 'strength', 'dosage_form', 'fda_number', 'medicine_class', 'low_stock', 'has_expiry', 'branches'])), fn ($value) => $value !== null);

            // Another pack for a product further up the file.
            if ($sku !== null && isset($bySku[$sku])) {
                if ($productColumns !== []) {
                    $fail(__('the product code :sku is on an earlier row. To add another pack, fill in only the SKU and the pack columns; to change the product, change the earlier row.', ['sku' => $sku]));
                } elseif ($pack === null) {
                    $fail(__('this row repeats the product code :sku but has no pack. Fill in the pack columns, or remove the row.', ['sku' => $sku]));
                } else {
                    $products[$bySku[$sku]]['packs'][] = $pack;
                }
                $this->checkBarcode($pack['barcode'] ?? null, $barcodes, $fail, null, $products[$bySku[$sku]]['existing']);

                continue;
            }

            $existing = $sku !== null ? MenuItem::withTrashed()->where('sku', $sku)->first() : null;
            $existing ??= ($v['barcode'] ?? null) !== null ? MenuItem::withTrashed()->where('barcode', $v['barcode'])->first() : null;

            // A variant (R7): its parent by SKU, earlier in the file or in
            // Products; name, category and price default to the parent's.
            $variantOf = $v['variant_of'] ?? null;
            $variantValues = [];
            foreach ($v as $field => $value) {
                if (str_starts_with($field, 'opt_') && $value !== null) {
                    $variantValues[substr($field, 4)] = $value;
                }
            }
            if ($variantOf !== null) {
                $inFile = isset($bySku[$variantOf]) ? $products[$bySku[$variantOf]] : null;
                $inProducts = $inFile ? null : MenuItem::with('category')->where('sku', $variantOf)->whereNull('parent_id')->first();
                if (! app(VariantService::class)->enabled()) {
                    $fail(__('this row is a variant, but Variants is switched off. Switch it on under Modules first.'));
                } elseif (! $inFile && ! $inProducts) {
                    $fail(__('"Variant of" :sku: no product has that SKU earlier in the file or in Products. Put the parent product\'s row first.', ['sku' => $variantOf]));
                } elseif ($variantValues === []) {
                    $fail(__('a variant row needs its Size, Colour or Style.'));
                } else {
                    $parentName = $inFile['name'] ?? $inProducts->name;
                    $v['name'] ??= $parentName.' — '.implode(' / ', $variantValues);
                    $v['category'] ??= $inFile['category'] ?? $inProducts?->category?->name;
                    $v['price'] ??= $inFile['price'] ?? number_format($inProducts->base_price / 100, 2, '.', '');
                    $existing ??= MenuItem::where('name', $v['name'])->whereNotNull('parent_id')->first();
                }
            }

            if (($v['name'] ?? null) === null) {
                $fail(__('the Name is empty. Every product needs a name.'));
            }
            if (($v['category'] ?? null) === null && ! $existing) {
                $fail(__('the Category is empty. Give each new product a category, e.g. Pain relief.'));
            }
            $priceWritten = ($v['price'] ?? null) !== null;
            foreach (['price' => 'Price', 'cost_price' => 'Cost price'] as $field => $label) {
                $value = $v[$field] ?? null;
                if ($value !== null && (! is_numeric($value = str_replace([',', 'GH₵', 'GHS', '₵'], '', $value)) || $value < 0)) {
                    $fail(__('the :label ":value" isn\'t an amount. Write it in cedis as a number, e.g. 12.50.', ['label' => $label, 'value' => $v[$field]]));
                    $value = null;
                }
                $v[$field] = $value;
            }
            if (! $priceWritten) {
                $fail(__('the Price is empty. Write the selling price in cedis, e.g. 12.50.'));
            } elseif ($v['price'] !== null && (float) $v['price'] <= 0) {
                $fail(__('the Price must be more than 0.'));
            }
            if ($sku !== null && mb_strlen($sku) > 64) {
                $fail(__('the SKU is longer than 64 characters. Shorten it.'));
            }
            if (mb_strlen((string) ($v['name'] ?? '')) > 255) {
                $fail(__('the Name is longer than 255 characters. Shorten it.'));
            }
            if (mb_strlen((string) ($v['unit_name'] ?? '')) > 30) {
                $fail(__('the Unit is longer than 30 characters. Use a short word, e.g. tablet or piece.'));
            }
            $this->checkBarcode($v['barcode'] ?? null, $barcodes, $fail, $existing?->id);
            $class = null;
            if (($v['medicine_class'] ?? null) !== null) {
                $class = self::CLASS_WORDS[mb_strtolower(trim($v['medicine_class']))] ?? null;
                if ($class === null) {
                    $fail(__('the Class ":value" isn\'t one we know. Use OTC, Pharmacy, POM or Controlled, or leave it empty if it isn\'t a medicine.', ['value' => $v['medicine_class']]));
                }
            }

            $lowStock = null;
            if (($v['low_stock'] ?? null) !== null) {
                $level = str_replace(',', '', $v['low_stock']);
                if (! is_numeric($level) || $level < 0 || $level > 1000000) {
                    $fail(__('the Low-stock level ":value" isn\'t a number. Write how many to warn below, e.g. 20, or 0 to never warn.', ['value' => $v['low_stock']]));
                } else {
                    $lowStock = (float) $level;
                }
            }
            $hasExpiry = null;
            if (($v['has_expiry'] ?? null) !== null) {
                $hasExpiry = self::YES_NO[mb_strtolower(trim($v['has_expiry']))] ?? null;
                if ($hasExpiry === null) {
                    $fail(__('Has expiry date ":value" should be Yes or No.', ['value' => $v['has_expiry']]));
                }
            }

            $branchIds = null;
            if (($v['branches'] ?? null) !== null) {
                $branchIds = [];
                foreach (array_filter(array_map('trim', explode(',', $v['branches']))) as $name) {
                    $id = $this->branchIds()[mb_strtolower($name)] ?? null;
                    if ($id === null) {
                        $fail(__('there\'s no branch called ":name". Use the branch names as they are in Branches, separated by commas, or leave it blank for every branch.', ['name' => $name]));
                    } else {
                        $branchIds[] = $id;
                    }
                }
            }

            $products[] = [
                'existing' => $existing,
                'branch_ids' => $branchIds,
                'low_stock' => $lowStock,
                'has_expiry' => $hasExpiry,
                'name' => $v['name'] ?? '',
                'category' => $v['category'] ?? null,
                'price' => $v['price'] ?? 0,
                'sku' => $sku,
                'barcode' => $v['barcode'] ?? null,
                'unit_name' => $v['unit_name'] ?? null,
                'cost_price' => $v['cost_price'] ?? null,
                'description' => $v['description'] ?? null,
                'medicine' => array_filter(['generic_name' => $v['generic_name'] ?? null, 'strength' => $v['strength'] ?? null, 'dosage_form' => $v['dosage_form'] ?? null, 'fda_number' => $v['fda_number'] ?? null, 'medicine_class' => $class], fn ($x) => $x !== null),
                'packs' => $pack ? [$pack] : [],
                'variant_of' => $variantOf,
                'variant_values' => $variantValues,
            ];
            if ($sku !== null) {
                $bySku[$sku] = array_key_last($products);
            }
            $this->checkBarcode($pack['barcode'] ?? null, $barcodes, $fail, null, $existing);
        }

        if ($rows === []) {
            $errors[] = __('The file has headings but no products. Add a row for each product under the headings.');
        }

        return $products;
    }

    /**
     * @param  array<string, ?string>  $v
     * @return array{name: string, units: string, price: string, cost_price: ?string, barcode: ?string}|null
     */
    private function pack(array $v, \Closure $fail): ?array
    {
        $columns = ['pack_name', 'pack_units', 'pack_price', 'pack_cost_price', 'pack_barcode'];
        if (array_filter(array_intersect_key($v, array_flip($columns)), fn ($value) => $value !== null) === []) {
            return null;
        }

        $ok = true;
        if (($v['pack_name'] ?? null) === null) {
            $fail(__('the Pack name is empty. Name the pack, e.g. Strip of 10 or Box.'));
            $ok = false;
        }
        if (! ctype_digit((string) ($v['pack_units'] ?? '')) || (int) $v['pack_units'] < 1) {
            $fail(__('the Pack units must be a whole number of 1 or more: how many units are in the pack, e.g. 10.'));
            $ok = false;
        }
        $price = str_replace([',', 'GH₵', 'GHS', '₵'], '', (string) ($v['pack_price'] ?? ''));
        if (! is_numeric($price) || $price <= 0) {
            $fail(__('the Pack price must be an amount in cedis, more than 0, e.g. 45.00.'));
            $ok = false;
        }
        $cost = ($v['pack_cost_price'] ?? null) === null ? null : str_replace([',', 'GH₵', 'GHS', '₵'], '', $v['pack_cost_price']);
        if ($cost !== null && (! is_numeric($cost) || $cost < 0)) {
            $fail(__('the Pack cost price must be an amount in cedis, e.g. 30.00.'));
            $ok = false;
        }

        return $ok ? ['name' => $v['pack_name'], 'units' => $v['pack_units'], 'price' => $price, 'cost_price' => $cost, 'barcode' => $v['pack_barcode'] ?? null] : null;
    }

    /**
     * @param  array<string, true>  $seen  barcodes earlier in the file
     */
    private function checkBarcode(?string $barcode, array &$seen, \Closure $fail, ?int $ownItemId, ?MenuItem $packOf = null): void
    {
        if ($barcode === null) {
            return;
        }
        if (! preg_match('/^[0-9A-Za-z-]{1,64}$/', $barcode)) {
            $fail(__('the barcode ":barcode" has characters a barcode can\'t have. Use digits, letters and dashes only.', ['barcode' => $barcode]));

            return;
        }
        if (isset($seen[$barcode])) {
            $fail(__('the barcode :barcode is on an earlier row too. Each barcode belongs to one product or pack.', ['barcode' => $barcode]));

            return;
        }
        $seen[$barcode] = true;

        // On a product or pack already in the app, other than the one this row updates.
        $ownPackIds = $packOf ? $packOf->packs()->pluck('id')->all() : [];
        $takenByItem = MenuItem::withTrashed()->where('barcode', $barcode)->when($ownItemId ?? $packOf?->id, fn ($q, $id) => $q->whereKeyNot($id))->exists();
        $takenByPack = ProductPack::where('barcode', $barcode)->whereNotIn('id', $ownPackIds)->exists();
        if ($takenByItem || $takenByPack) {
            $fail(__('the barcode :barcode is already on another product or pack. Check the number, or remove it from the other one first.', ['barcode' => $barcode]));
        }
    }

    /** @var array<string, int>|null branch name (lower case) => id */
    private ?array $branchNames = null;

    /** @return array<string, int> */
    private function branchIds(): array
    {
        return $this->branchNames ??= Branch::pluck('id', 'name')->mapWithKeys(fn ($id, $name) => [mb_strtolower($name) => (int) $id])->all();
    }

    /** @param  class-string<MenuItem|Category>  $model */
    private function uniqueSlug(string $model, string $name): string
    {
        $base = Str::slug($name) ?: 'item';
        $slug = $base;
        for ($n = 2; $model::query()->when(method_exists($model, 'bootSoftDeletes'), fn ($q) => $q->withTrashed())->where('slug', $slug)->exists(); $n++) {
            $slug = "{$base}-{$n}";
        }

        return $slug;
    }

    /** The template's example rows: a product with two packs. */
    public function templateRows(): array
    {
        return [
            self::TEMPLATE_HEADINGS,
            ['Paracetamol 500mg', 'Pain relief', '0.50', 'PARA500', '6151100000017', 'tablet', '0.30', '', 'Strip of 10', '10', '4.50', '3.00', '6151100000024', '200', 'Yes', ''],
            ['', '', '', 'PARA500', '', '', '', '', 'Box of 100', '100', '40.00', '28.00', '6151100000031', '', '', ''],
        ];
    }
}
