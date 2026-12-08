<?php

namespace App\Services\Menu;

use App\Models\Branch;
use App\Models\BranchPrice;
use App\Models\MenuItem;
use App\Models\ProductPack;
use App\Services\Settings\SettingsService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use WeakMap;

/**
 * Prices per branch, and online prices (owner-approved 2026-11-30, GAP 16).
 * The one place a selling price is worked out (MenuPricingService asks here).
 *
 * - Off (the `prices_by_branch` setting, the default): every branch sells at
 *   the product's (or pack's) own price, exactly as before. Online, its
 *   online_price if set.
 * - On: a branch's own row (branch_prices) wins; with none it uses the
 *   product's own price. Online, the branch's online price, else its own
 *   price.
 * - The website and the till show the price they'll charge: a request says
 *   which branch and channel it's for (useFor()), and products and packs
 *   loaded during it carry that price in base_price / price for display
 *   (AppServiceProvider's listeners). The real price is kept and put back
 *   before any save, and pricing reads the real one, so nothing is written.
 * - Set by owners and general managers (a GM for their branches). Turned
 *   off again, one branch's prices become everyone's.
 */
class BranchPriceService
{
    public const SETTING = 'prices_by_branch';

    /** @var array<string, BranchPrice|null> "branch|item|pack" => row */
    private array $rows = [];

    private ?int $displayBranchId = null;

    private bool $displayOnline = false;

    private bool $displaying = false;

    /** @var WeakMap<object, array{0: int, 1: int}> model => [real price, shown price] */
    private WeakMap $shown;

    public function __construct(private readonly SettingsService $settings)
    {
        $this->shown = new WeakMap;
    }

    /** Read once per request: show() asks for every product loaded (Sentry PHP-LARAVEL-13). */
    private ?bool $enabled = null;

    public function enabled(): bool
    {
        return $this->enabled ??= $this->settings->getBool(self::SETTING);
    }

    /** A product's price, per unit (per kg for a weighed item), at a branch, at the counter or online. */
    public function unit(MenuItem $item, ?int $branchId, bool $online = false): int
    {
        $base = $this->real($item, 'base_price');
        $row = $branchId !== null && $this->enabled() ? $this->row($branchId, $item->id, null) : null;

        if ($row) {
            return $online ? ($row->online_price ?? $row->price) : $row->price;
        }

        return $online ? (int) ($item->online_price ?? $base) : $base;
    }

    /** A pack's price at a branch, at the counter or online. */
    public function pack(ProductPack $pack, ?int $branchId, bool $online = false): int
    {
        $base = $this->real($pack, 'price');
        $row = $branchId !== null && $this->enabled() ? $this->row($branchId, $pack->menu_item_id, $pack->id) : null;

        if ($row) {
            return $online ? ($row->online_price ?? $row->price) : $row->price;
        }

        return $online ? (int) ($pack->online_price ?? $base) : $base;
    }

    // ── Showing the right price on the website and at the till ──────────

    /** This request shows prices for a branch, at the counter or online. */
    public function useFor(?Branch $branch, bool $online): void
    {
        $this->displaying = true;
        $this->rows = [];
        $this->loaded = [];
        $this->displayBranchId = $branch?->id;
        $this->displayOnline = $online;
    }

    /** A product or pack just loaded: show the price this request charges. */
    public function show(MenuItem|ProductPack $model): void
    {
        if (! $this->displaying) {
            return;
        }
        $field = $model instanceof MenuItem ? 'base_price' : 'price';
        $attributes = $model->getAttributes();
        // Loaded without its price (a short column list) or its id: nothing to show.
        if (! array_key_exists($field, $attributes) || ! isset($attributes['id']) || ($model instanceof ProductPack && ! isset($attributes['menu_item_id']))) {
            return;
        }
        $real = (int) $attributes[$field];
        $this->shown[$model] = [$real, $real];
        $price = $model instanceof MenuItem
            ? $this->unit($model, $this->displayBranchId, $this->displayOnline)
            : $this->pack($model, $this->displayBranchId, $this->displayOnline);
        $this->shown[$model] = [$real, $price];
        $model->setRawAttributes([...$model->getAttributes(), $field => $price], true);
    }

    /** About to be saved: put the real price back unless someone changed it. */
    public function restore(MenuItem|ProductPack $model): void
    {
        if (! isset($this->shown[$model])) {
            return;
        }
        [$real, $shown] = $this->shown[$model];
        $field = $model instanceof MenuItem ? 'base_price' : 'price';
        if ((int) $model->{$field} === $shown) {
            $model->setRawAttributes([...$model->getAttributes(), $field => $real], true);
        }
        unset($this->shown[$model]);
    }

    private function real(MenuItem|ProductPack $model, string $field): int
    {
        return isset($this->shown[$model]) ? $this->shown[$model][0] : (int) $model->{$field};
    }

    /** @var array<int, true> branches whose rows are all loaded */
    private array $loaded = [];

    private function row(int $branchId, int $itemId, ?int $packId): ?BranchPrice
    {
        // A branch's rows load once per request (a menu shows many products).
        if (! isset($this->loaded[$branchId])) {
            foreach (BranchPrice::where('branch_id', $branchId)->get() as $r) {
                $this->rows[$r->branch_id.'|'.$r->menu_item_id.'|'.($r->product_pack_id ?? '')] = $r;
            }
            $this->loaded[$branchId] = true;
        }

        return $this->rows["$branchId|$itemId|".($packId ?? '')] ?? null;
    }

    // ── Setting prices (owner and general managers) ─────────────────────

    /**
     * A product's prices at each branch, for the edit page.
     *
     * @return Collection<int, BranchPrice> keyed "branch|pack"
     */
    public function rowsFor(MenuItem $item): Collection
    {
        return BranchPrice::where('menu_item_id', $item->id)->get()->keyBy(fn (BranchPrice $r) => $r->branch_id.'|'.($r->product_pack_id ?? ''));
    }

    /**
     * Save a product's branch prices (cedis in). A blank price means "the
     * product's own price" (the row goes). Only branches in $allowed.
     *
     * @param  array<int|string, array<string, array{price?: ?string, online_price?: ?string}>>  $input  branch_id => ("item" | pack id) => prices
     * @param  list<int>  $allowed
     */
    public function save(MenuItem $item, array $input, array $allowed): void
    {
        $packs = $item->packs()->pluck('id')->map(fn ($id) => (int) $id)->all();
        $errors = [];
        $writes = [];

        foreach ($input as $branchId => $targets) {
            $branchId = (int) $branchId;
            if (! in_array($branchId, $allowed, true)) {
                continue;
            }
            foreach ((array) $targets as $target => $prices) {
                $packId = $target === 'item' ? null : (int) $target;
                if ($packId !== null && ! in_array($packId, $packs, true)) {
                    continue;
                }
                $price = trim((string) ($prices['price'] ?? ''));
                $online = trim((string) ($prices['online_price'] ?? ''));
                foreach (['price' => $price, 'online_price' => $online] as $f => $v) {
                    if ($v !== '' && (! is_numeric($v) || (float) $v < 0.01)) {
                        $errors["prices.$branchId.$target.$f"] = __('Enter a price in cedis, more than 0, e.g. 45.00, or leave it blank to use the usual price.');
                    }
                }
                if ($price === '' && $online !== '') {
                    $errors["prices.$branchId.$target.price"] = __('Enter this branch\'s shop price too, or clear the online price.');
                }
                $writes[] = [$branchId, $packId, $price, $online];
            }
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        DB::transaction(function () use ($item, $writes) {
            foreach ($writes as [$branchId, $packId, $price, $online]) {
                $match = ['branch_id' => $branchId, 'menu_item_id' => $item->id, 'product_pack_id' => $packId];
                if ($price === '') {
                    BranchPrice::where($match)->delete();
                } else {
                    BranchPrice::updateOrCreate($match, ['price' => (int) round((float) $price * 100), 'online_price' => $online === '' ? null : (int) round((float) $online * 100)]);
                }
            }
        });
        $this->rows = [];
        $this->loaded = [];
    }

    /**
     * Turn branch prices on, or off. Off: $fromBranchId's prices (its own,
     * where it has them) become every branch's, then branch rows go.
     */
    public function setEnabled(bool $on, ?int $fromBranchId = null): int
    {
        if ($on) {
            $this->settings->setBool(self::SETTING, true);
            $this->enabled = true;

            return 0;
        }
        if ($fromBranchId === null) {
            throw ValidationException::withMessages(['from_branch_id' => __('Choose which branch\'s prices every branch will use.')]);
        }

        $copied = DB::transaction(function () use ($fromBranchId) {
            $copied = 0;
            foreach (BranchPrice::where('branch_id', $fromBranchId)->get() as $row) {
                $values = ['online_price' => $row->online_price];
                if ($row->product_pack_id) {
                    ProductPack::whereKey($row->product_pack_id)->update([...$values, 'price' => $row->price]);
                } else {
                    MenuItem::withTrashed()->whereKey($row->menu_item_id)->update([...$values, 'base_price' => $row->price]);
                }
                $copied++;
            }
            BranchPrice::query()->delete();
            $this->settings->setBool(self::SETTING, false);
            $this->enabled = false;

            return $copied;
        });
        $this->rows = [];
        $this->loaded = [];

        return $copied;
    }
}
