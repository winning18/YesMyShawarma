<?php

namespace App\Services\Cart;

use App\Exceptions\OrderPlacementException;
use App\Models\Branch;
use App\Models\MenuItem;
use App\Services\Menu\MenuPricingService;
use App\Services\Orders\Data\PlaceOrderItemData;
use App\Services\Promotions\PromotionService;
use App\Services\Settings\BusinessType;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Session-based — no login required for guest checkout. A cart belongs to
 * exactly one branch at a time (an order is placed from one branch), so
 * switching branch moves the cart over (moveToBranch) rather than mixing
 * branches.
 */
class CartService
{
    public const MAX_LINE_QUANTITY = 20;

    /** A pharmacy or shop sells 100 tablets or 48 bottles on one line (R3). */
    public const MAX_RETAIL_LINE_QUANTITY = 9999;

    /** The weights a customer can choose online for a weighed item, in grams (R8, owner). */
    public const WEIGHT_STEPS = [500, 1000, 1500, 2000, 2500, 3000, 4000, 5000];

    public static function maxLineQuantity(): int
    {
        return app(BusinessType::class)->isRestaurant() ? self::MAX_LINE_QUANTITY : self::MAX_RETAIL_LINE_QUANTITY;
    }

    public function __construct(
        private readonly Request $request,
        private readonly MenuPricingService $pricing,
        private readonly PromotionService $promotions,
    ) {}

    /**
     * @param  array<int, int>  $optionQuantities  option_id => quantity
     */
    public function add(int $branchId, int $menuItemId, int $quantity, ?string $notes, array $optionQuantities, ?int $packId = null, ?int $weightGrams = null): void
    {
        if ($this->branchId() !== null && $this->branchId() !== $branchId) {
            $this->moveToBranch(Branch::findOrFail($branchId));
        }

        $cart = $this->raw();
        $cart['branch_id'] = $branchId;

        $quantity = max(1, $quantity);

        // Same item, same notes, same exact options AND quantities — bump
        // the existing line's quantity instead of adding a second,
        // identical line the customer would have no reason to expect. A
        // different option quantity (e.g. this time with 2x cheese instead
        // of 1x) is a genuinely different line, not a merge candidate — see
        // MenuPricingService's "fixed total for the line" pricing.
        foreach ($cart['items'] as &$item) {
            if ($this->isSameLine($item, $menuItemId, $notes, $optionQuantities, $packId) && ($item['weight_grams'] ?? null) === $weightGrams) {
                $item['quantity'] = min(self::maxLineQuantity(), $item['quantity'] + $quantity);
                $this->save($cart);

                return;
            }
        }
        unset($item);

        $cart['items'][] = [
            'id' => (string) Str::uuid(),
            'menu_item_id' => $menuItemId,
            'quantity' => min(self::maxLineQuantity(), $quantity),
            'notes' => $notes,
            'options' => $optionQuantities,
            // A pharmacy's or shop's pack, and a price changed at the till (R3).
            'pack_id' => $packId,
            // A weighed item's weight (R8).
            'weight_grams' => $weightGrams,
            'price' => null,
            'price_changed_by' => null,
        ];

        $this->save($cart);
    }

    /**
     * A price changed at the till (R3), approved by a manager; null puts the
     * list price back.
     */
    public function setPrice(string $lineId, ?int $pesewas, ?int $approvedBy): void
    {
        $cart = $this->raw();

        foreach ($cart['items'] as &$item) {
            if ($item['id'] === $lineId) {
                $item['price'] = $pesewas;
                $item['price_changed_by'] = $pesewas === null ? null : $approvedBy;
            }
        }
        unset($item);

        $this->save($cart);
    }

    /**
     * @param  array<string, mixed>  $item
     * @param  array<int, int>  $optionQuantities
     */
    private function isSameLine(array $item, int $menuItemId, ?string $notes, array $optionQuantities, ?int $packId = null): bool
    {
        return $item['menu_item_id'] === $menuItemId
            && ($item['pack_id'] ?? null) === $packId
            && ($item['price'] ?? null) === null
            && $item['notes'] === $notes
            && $this->sameOptions($item['options'], $optionQuantities);
    }

    /**
     * @param  array<int, int>  $a
     * @param  array<int, int>  $b
     */
    private function sameOptions(array $a, array $b): bool
    {
        ksort($a);
        ksort($b);

        return $a === $b;
    }

    /**
     * A unit with a serial (R9): onto that product's line, one unit per
     * serial, never the same serial twice.
     */
    public function addSerial(int $branchId, int $menuItemId, string $serial): void
    {
        $cart = $this->raw();
        $cart['branch_id'] ??= $branchId;
        foreach ($cart['items'] as $item) {
            if (in_array($serial, $item['serials'] ?? [], true)) {
                throw ValidationException::withMessages(['code' => __(':serial is already in this sale.', ['serial' => $serial])]);
            }
        }
        foreach ($cart['items'] as &$item) {
            if ($item['menu_item_id'] === $menuItemId && ($item['serials'] ?? []) !== []) {
                $item['serials'][] = $serial;
                $item['quantity'] = count($item['serials']);
                $this->save($cart);

                return;
            }
        }
        unset($item);

        $cart['items'][] = ['id' => (string) Str::uuid(), 'menu_item_id' => $menuItemId, 'quantity' => 1, 'notes' => null, 'options' => [], 'pack_id' => null, 'weight_grams' => null, 'serials' => [$serial], 'price' => null, 'price_changed_by' => null];
        $this->save($cart);
    }

    public function updateQuantity(string $lineId, int $quantity): void
    {
        $cart = $this->raw();

        foreach ($cart['items'] as &$item) {
            // A line of serial units changes by scanning or removing, never by number (R9).
            if ($item['id'] === $lineId && ($item['serials'] ?? []) !== []) {
                continue;
            }
            if ($item['id'] === $lineId) {
                $item['quantity'] = max(1, min(self::maxLineQuantity(), $quantity));
            }
        }

        $this->save($cart);
    }

    /**
     * Only ever adjusts an option already present on the line — the cart
     * page can tweak how many of an already-chosen extra it wants, but
     * can't add or remove which options are selected at all (that would
     * need re-validating group min/max/required, which this cheap,
     * single-field update deliberately doesn't do).
     */
    public function updateOptionQuantity(string $lineId, int $optionId, int $quantity): void
    {
        $cart = $this->raw();

        foreach ($cart['items'] as &$item) {
            if ($item['id'] === $lineId && array_key_exists($optionId, $item['options'])) {
                $item['options'][$optionId] = max(1, min(MenuPricingService::MAX_OPTION_QUANTITY, $quantity));
            }
        }

        $this->save($cart);
    }

    public function remove(string $lineId): void
    {
        $cart = $this->raw();
        $cart['items'] = array_values(array_filter($cart['items'], fn ($item) => $item['id'] !== $lineId));

        if (empty($cart['items'])) {
            $cart['branch_id'] = null;
        }

        $this->save($cart);
    }

    /**
     * Switching branch carries the cart over rather than emptying it
     * (owner decision 2026-11-10): every line the new branch can still sell
     * as-is stays, the rest are removed and their names returned so the
     * customer is told exactly what went.
     *
     * @return list<string> names of the items removed
     */
    public function moveToBranch(Branch $branch): array
    {
        $cart = $this->raw();

        if ($cart['branch_id'] === $branch->id || empty($cart['items'])) {
            return [];
        }

        $kept = [];
        $removed = [];

        foreach ($cart['items'] as $item) {
            try {
                $this->pricing->priceItem($branch, $this->toItemData($item), $this->online());
                $kept[] = $item;
            } catch (OrderPlacementException) {
                $removed[] = MenuItem::find($item['menu_item_id'])->name ?? __('An item');
            }
        }

        $this->save(['branch_id' => $kept ? $branch->id : null, 'items' => $kept]);

        return array_values(array_unique($removed));
    }

    /** Whether this cart is priced at online prices: the website's is; the till's isn't (PosCartService). */
    protected function online(): bool
    {
        return true;
    }

    /**
     * Prices that changed since this cart last showed them (owner,
     * 2026-11-30: a branch price changed during an open sale). Each is said
     * once: the new price is remembered as seen. A price changed at the till
     * is the cashier's own, so it never counts.
     *
     * @return list<string> e.g. "Price of Milo changed to GH₵ 50.00"
     */
    public function priceChanges(): array
    {
        $cart = $this->raw();
        $branch = $cart['branch_id'] ? Branch::find($cart['branch_id']) : null;
        if (! $branch || empty($cart['items'])) {
            return [];
        }

        $notes = [];
        $changed = false;
        foreach ($cart['items'] as $k => $item) {
            if (($item['price'] ?? null) !== null) {
                continue;
            }
            try {
                $priced = $this->pricing->priceItem($branch, $this->toItemData($item), $this->online());
            } catch (OrderPlacementException) {
                continue;
            }
            $now = (int) $priced['unit_price_snapshot'];
            $seen = $item['seen_price'] ?? null;
            if ($seen !== null && $seen !== $now) {
                $notes[] = __('Price of :name changed to GH₵ :price', ['name' => $priced['name_snapshot'], 'price' => number_format($now / 100, 2)]);
            }
            if ($seen !== $now) {
                $cart['items'][$k]['seen_price'] = $now;
                $changed = true;
            }
        }
        if ($changed) {
            $this->save($cart);
        }

        return $notes;
    }

    /** How many lines are in the cart, without pricing them. */
    public function itemCount(): int
    {
        return count($this->raw()['items']);
    }

    public function clear(): void
    {
        $this->request->session()->forget($this->sessionKey());
    }

    public function branchId(): ?int
    {
        return $this->raw()['branch_id'];
    }

    public function isEmpty(): bool
    {
        return empty($this->raw()['items']);
    }

    public function count(): int
    {
        return collect($this->raw()['items'])->sum('quantity');
    }

    /**
     * @return array{branch: ?Branch, lines: list<array<string, mixed>>, subtotal: int, dropped: string[]}
     */
    public function summary(): array
    {
        $cart = $this->raw();

        if (! $cart['branch_id'] || empty($cart['items'])) {
            return ['branch' => null, 'lines' => [], 'subtotal' => 0, 'dropped' => []];
        }

        $branch = Branch::find($cart['branch_id']);

        if (! $branch) {
            $this->clear();

            return ['branch' => null, 'lines' => [], 'subtotal' => 0, 'dropped' => []];
        }

        $lines = [];
        $dropped = [];
        $subtotal = 0;
        $stillValidItems = [];

        foreach ($cart['items'] as $item) {
            try {
                $priced = $this->pricing->priceItem($branch, $this->toItemData($item), $this->online());
            } catch (OrderPlacementException $e) {
                $dropped[] = $e->getMessage();

                continue;
            }

            $priced['line_id'] = $item['id'];
            $lines[] = $priced;
            $subtotal += $priced['line_total'];
            $stillValidItems[] = $item;
        }

        if (count($stillValidItems) !== count($cart['items'])) {
            $cart['items'] = $stillValidItems;
            $this->save($cart);
        }

        // Appended for display only, never written back into the stored
        // cart — recomputed fresh on every summary() call, so it always
        // reflects whatever's actually in the cart right now (today's
        // promotion, current quantities), with nothing to keep in sync by
        // hand. $subtotal is already set above from the real lines alone;
        // a free line's own 0 price can never change it either way.
        $lines = $this->promotions->appendFreeLines($this->promotions->findActiveAutomatic($branch), $lines);

        return ['branch' => $branch, 'lines' => $lines, 'subtotal' => $subtotal, 'dropped' => $dropped];
    }

    /**
     * @return PlaceOrderItemData[]
     */
    public function toPlaceOrderItems(): array
    {
        return array_map(
            fn (array $item) => $this->toItemData($item),
            $this->raw()['items'],
        );
    }

    /**
     * @param  array<string, mixed>  $item
     */
    private function toItemData(array $item): PlaceOrderItemData
    {
        return new PlaceOrderItemData(
            menuItemId: $item['menu_item_id'],
            quantity: $item['quantity'],
            notes: $item['notes'],
            optionQuantities: $item['options'],
            packId: $item['pack_id'] ?? null,
            unitPriceOverride: $item['price'] ?? null,
            priceChangedBy: $item['price_changed_by'] ?? null,
            weightGrams: $item['weight_grams'] ?? null,
            serials: $item['serials'] ?? [],
        );
    }

    /**
     * @return array{branch_id: ?int, items: list<array<string, mixed>>}
     */
    /** The cart as stored, for parking it as a held sale (R3). */
    public function export(): array
    {
        return $this->raw();
    }

    /** A held sale's cart put back (R3); its lines are re-priced as usual. */
    public function restore(array $cart): void
    {
        $this->save(['branch_id' => $cart['branch_id'] ?? null, 'items' => array_values($cart['items'] ?? [])]);
    }

    private function raw(): array
    {
        $cart = $this->request->session()->get($this->sessionKey(), ['branch_id' => null, 'items' => []]);
        $cart['items'] = array_map($this->normalizeItem(...), $cart['items']);

        return $cart;
    }

    /**
     * A cart already sitting in a customer's session from before the
     * options shape changed from a flat option_ids list to an
     * option_id => quantity map carries the old key — normalise it here so
     * an in-progress session survives a deploy instead of crashing on its
     * next page load. Every option defaults to quantity 1, exactly what it
     * already meant under the old, quantity-less shape.
     *
     * @param  array<string, mixed>  $item
     * @return array<string, mixed>
     */
    private function normalizeItem(array $item): array
    {
        if (! array_key_exists('options', $item) && array_key_exists('option_ids', $item)) {
            $item['options'] = array_fill_keys($item['option_ids'], 1);
            unset($item['option_ids']);
        }

        $item['options'] ??= [];

        return $item;
    }

    /**
     * @param  array{branch_id: ?int, items: list<array<string, mixed>>}  $cart
     */
    private function save(array $cart): void
    {
        $this->request->session()->put($this->sessionKey(), $cart);
    }

    /**
     * Overridden by PosCartService so a staff member's POS cart can never
     * collide with a guest customer's checkout cart in the same browser
     * session — both guards share one session store (see config/auth.php),
     * and this class's session key was previously a single shared constant.
     */
    protected function sessionKey(): string
    {
        return 'cart';
    }
}
