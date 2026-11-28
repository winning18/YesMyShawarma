<?php

namespace App\Services\Insurance;

use App\Models\MenuItem;
use App\Models\Payer;
use App\Models\PayerPrice;
use App\Support\Money;
use Illuminate\Support\Facades\DB;
use OpenSpout\Reader\CSV\Reader as CsvReader;
use OpenSpout\Reader\XLSX\Reader as XlsxReader;
use RuntimeException;

/**
 * A scheme's price list from a spreadsheet (R6, 2026-11-28), e.g. the NHIS
 * Medicines List: one row per product (or pack) the scheme covers, with its
 * code and price. A product is found by SKU, then barcode, then its exact
 * name. Every row is checked first; with any error nothing is saved. A row
 * for a product already priced updates it.
 */
class PayerPriceImportService
{
    private const HEADINGS = [
        'sku' => 'sku', 'product code' => 'sku', 'barcode' => 'barcode', 'name' => 'name', 'product' => 'name',
        'pack' => 'pack', 'pack name' => 'pack', 'code' => 'code', 'nhis code' => 'code', 'scheme code' => 'code',
        'price' => 'price', 'nhis price' => 'price', 'scheme price' => 'price',
    ];

    /** @return array{ok: true, saved: int}|array{ok: false, errors: list<string>} */
    public function import(Payer $payer, string $path, string $extension): array
    {
        $reader = match (strtolower($extension)) {
            'csv', 'txt' => new CsvReader,
            'xlsx' => new XlsxReader,
            default => throw new RuntimeException(__('The file must be a CSV or an Excel (.xlsx) file.')),
        };
        $reader->open($path);

        $fields = null;
        $rows = [];
        foreach ($reader->getSheetIterator() as $sheet) {
            $n = 0;
            foreach ($sheet->getRowIterator() as $row) {
                $n++;
                $cells = array_map(fn ($c) => trim((string) $c), $row->toArray());
                if ($fields === null) {
                    $fields = array_map(fn ($h) => self::HEADINGS[mb_strtolower(trim($h, " \t\u{FEFF}"))] ?? null, $cells);

                    continue;
                }
                if (implode('', $cells) !== '') {
                    $values = [];
                    foreach ($fields as $i => $f) {
                        if ($f) {
                            $values[$f] = ($cells[$i] ?? '') === '' ? null : $cells[$i];
                        }
                    }
                    $rows[] = [$n, $values];
                }
            }
            break;
        }
        $reader->close();

        if (! $fields || ! in_array('price', $fields, true) || ! array_intersect(['sku', 'barcode', 'name'], $fields)) {
            throw new RuntimeException(__('The first row must be the headings: SKU (or Barcode or Name), Pack (optional), Code and Price.'));
        }

        $errors = [];
        $found = [];
        foreach ($rows as [$n, $v]) {
            $product = (($v['sku'] ?? null) ? MenuItem::where('sku', $v['sku'])->first() : null)
                ?? (($v['barcode'] ?? null) ? MenuItem::where('barcode', $v['barcode'])->first() : null)
                ?? (($v['name'] ?? null) ? MenuItem::where('name', $v['name'])->first() : null);
            if (! $product) {
                $errors[] = __('Row :n: no product matches ":what". Check the SKU or name against Products.', ['n' => $n, 'what' => $v['sku'] ?? $v['barcode'] ?? $v['name'] ?? '']);

                continue;
            }
            $pack = null;
            if ($v['pack'] ?? null) {
                $pack = $product->packs()->where('name', $v['pack'])->first();
                if (! $pack) {
                    $errors[] = __('Row :n: :product has no pack called ":pack".', ['n' => $n, 'product' => $product->name, 'pack' => $v['pack']]);

                    continue;
                }
            }
            $price = str_replace([',', 'GH₵', 'GHS', '₵'], '', (string) ($v['price'] ?? ''));
            if (! is_numeric($price) || $price < 0) {
                $errors[] = __('Row :n: the Price must be an amount in cedis, e.g. 4.50.', ['n' => $n]);

                continue;
            }
            $found[] = ['menu_item_id' => $product->id, 'product_pack_id' => $pack?->id, 'code' => $v['code'] ?? null, 'price' => Money::toPesewas($price)];
        }

        if ($errors !== []) {
            return ['ok' => false, 'errors' => $errors];
        }

        DB::transaction(function () use ($payer, $found) {
            foreach ($found as $row) {
                PayerPrice::updateOrCreate(
                    ['payer_id' => $payer->id, 'menu_item_id' => $row['menu_item_id'], 'product_pack_id' => $row['product_pack_id']],
                    ['code' => $row['code'], 'price' => $row['price']],
                );
            }
        });

        return ['ok' => true, 'saved' => count($found)];
    }
}
