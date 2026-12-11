<?php

namespace App\Http\Controllers;

use App\Exceptions\OrderPlacementException;
use App\Models\Branch;
use App\Models\MenuItem;
use App\Services\Cart\CartService;
use App\Services\Menu\MenuPricingService;
use App\Services\Orders\Data\PlaceOrderItemData;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class CartController extends Controller
{
    public function show(CartService $cart): View
    {
        return view('cart.show', $cart->summary());
    }

    public function add(Request $request, CartService $cart, MenuPricingService $pricing): RedirectResponse
    {
        $validated = $request->validate([
            'branch_id' => ['required', 'integer', 'exists:branches,id'],
            'menu_item_id' => ['required', 'integer', 'exists:menu_items,id'],
            'quantity' => ['required', 'integer', 'min:1', 'max:'.CartService::maxLineQuantity()],
            'notes' => ['nullable', 'string', 'max:255'],
            'option_ids' => ['array'],
            'option_ids.*' => ['integer'],
            // Only meaningful for an id also present in option_ids — a
            // quantity submitted for an option that isn't actually
            // selected is simply never read. Absent entirely for a
            // single-select group's option, which is always exactly one.
            'option_qty' => ['array'],
            'option_qty.*' => ['integer', 'min:1', 'max:'.MenuPricingService::MAX_OPTION_QUANTITY],
            // Website themes' quick Add buttons: back to the same spot on
            // a long page (One-page's menu section) rather than its top.
            'return_anchor' => ['nullable', 'string', 'regex:/^[a-z0-9-]{1,80}$/'],
            // A weighed item's weight, one of the fixed steps (R8).
            'weight_grams' => ['nullable', 'integer', 'in:'.implode(',', CartService::WEIGHT_STEPS)],
        ]);

        $branch = Branch::findOrFail($validated['branch_id']);
        $optionQuantities = $this->optionQuantities($validated);

        // A pharmacy's prescription-only medicine isn't sold online (R5).
        if (($product = MenuItem::find($validated['menu_item_id'])) && $product->needsPrescription()) {
            return back()->withErrors(['menu_item_id' => OrderPlacementException::prescriptionNeeded($product->name)->getMessage()]);
        }

        try {
            $pricing->priceItem($branch, new PlaceOrderItemData(
                menuItemId: $validated['menu_item_id'],
                quantity: $validated['quantity'],
                notes: $validated['notes'] ?? null,
                optionQuantities: $optionQuantities,
                weightGrams: $validated['weight_grams'] ?? null,
            ));
        } catch (OrderPlacementException $e) {
            return back()->withErrors(['menu_item_id' => $e->getMessage()]);
        }

        $cart->add(
            $validated['branch_id'],
            $validated['menu_item_id'],
            $validated['quantity'],
            $validated['notes'] ?? null,
            $optionQuantities,
            null,
            $validated['weight_grams'] ?? null,
        );

        // Shown by the pixel on the page this redirects to.
        if ($added = MenuItem::find($validated['menu_item_id'])) {
            app(\App\Services\Marketing\FacebookPixel::class)->track($request, 'AddToCart', [
                'content_ids' => [(string) $added->id], 'content_name' => $added->name, 'content_type' => 'product',
                'value' => round($added->base_price * $validated['quantity'] / 100, 2), 'currency' => 'GHS',
            ], next: true);
        }

        $back = isset($validated['return_anchor'])
            ? redirect()->to(url()->previous().'#'.$validated['return_anchor'])
            : back();

        return $back->with('added_to_cart', true);
    }

    /**
     * Returns the fresh summary rather than a bare redirect — a
     * buy_x_get_y_free promotion's free line depends on every paid line
     * of the same menu item combined, so a quantity change on ANY one of
     * them can change the free line's own quantity too (or create/remove
     * it entirely). The page's own JS applies this response wholesale
     * instead of recomputing the changed line in isolation, which could
     * never know about that cross-line effect on its own.
     */
    public function updateQuantity(Request $request, string $line, CartService $cart): JsonResponse
    {
        $validated = $request->validate(['quantity' => ['required', 'integer', 'min:1', 'max:'.CartService::maxLineQuantity()]]);

        $cart->updateQuantity($line, $validated['quantity']);

        return response()->json($this->summaryPayload($cart));
    }

    /** See updateQuantity()'s docblock — same reasoning. */
    public function updateOptionQuantity(Request $request, string $line, int $option, CartService $cart): JsonResponse
    {
        $validated = $request->validate([
            'quantity' => ['required', 'integer', 'min:1', 'max:'.MenuPricingService::MAX_OPTION_QUANTITY],
        ]);

        $cart->updateOptionQuantity($line, $option, $validated['quantity']);

        return response()->json($this->summaryPayload($cart));
    }

    /**
     * @return array{lines: list<array<string, mixed>>, subtotal: int}
     */
    private function summaryPayload(CartService $cart): array
    {
        $summary = $cart->summary();

        return ['lines' => $summary['lines'], 'subtotal' => $summary['subtotal']];
    }

    /**
     * @param  array<string, mixed>  $validated
     * @return array<int, int> option_id => quantity
     */
    private function optionQuantities(array $validated): array
    {
        $qty = $validated['option_qty'] ?? [];

        return collect($validated['option_ids'] ?? [])
            ->mapWithKeys(fn (int $id) => [$id => $qty[$id] ?? 1])
            ->all();
    }

    public function remove(string $line, CartService $cart): RedirectResponse
    {
        $cart->remove($line);

        return back();
    }
}
