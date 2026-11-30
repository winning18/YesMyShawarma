<?php

namespace App\Http\Controllers;

use App\Models\MenuItem;
use App\Services\Menu\VariantService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * A product's sizes and colours, on its edit page (R7, 2026-11-28; the
 * `variants` module, shops and pharmacies). VariantService does the work.
 */
class VariantController extends Controller
{
    public function options(Request $request, MenuItem $menuItem, VariantService $variants): RedirectResponse
    {
        Gate::authorize('menu.edit_content');

        $v = $request->validate([
            'options' => ['required', 'array'],
            'options.*.name' => ['nullable', 'string', 'max:30'],
            'options.*.values' => ['nullable', 'string', 'max:500'],
        ]);
        $made = $variants->setOptions($menuItem, collect($v['options'])->mapWithKeys(fn ($o) => [trim((string) ($o['name'] ?? '')) => (string) ($o['values'] ?? '')])->all());

        return redirect()->to(route('dashboard.menu-items.edit', $menuItem).'#variants')
            ->with('status', trans_choice('{0} Options saved; no new variants.|{1} Options saved: 1 new variant.|[2,*] Options saved: :count new variants.', $made));
    }

    /** Every row of the sizes and colours table at once (owner, 2026-11-30). */
    public function saveAll(Request $request, MenuItem $menuItem, VariantService $variants): RedirectResponse
    {
        Gate::authorize('menu.edit_content');
        $request->validate(['variants' => ['required', 'array']]);

        $saved = $variants->updateVariants($menuItem, (array) $request->input('variants'));

        return redirect()->to(route('dashboard.menu-items.edit', $menuItem).'#variants')
            ->with('status', trans_choice('{1} 1 variant saved.|[2,*] :count variants saved.', $saved));
    }

    public function update(Request $request, MenuItem $menuItem, MenuItem $variant, VariantService $variants): RedirectResponse
    {
        Gate::authorize('menu.edit_content');
        abort_unless($variant->parent_id === $menuItem->id, 404);

        $v = $request->validate([
            'price' => ['required', 'numeric', 'min:0.01'],
            'barcode' => ['nullable', 'string', 'max:64', 'regex:/^[0-9A-Za-z-]+$/'],
            'sku' => ['nullable', 'string', 'max:64'],
        ]);
        $variants->updateVariant($variant, [...$v, 'is_active' => $request->boolean('is_active')]);

        return redirect()->to(route('dashboard.menu-items.edit', $menuItem).'#variants')->with('status', __(':name saved.', ['name' => $variant->variantLabel()]));
    }
}
