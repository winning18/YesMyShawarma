{{--
    Sizes and colours (R7, 2026-11-28; VariantController): set the options
    and each combination becomes a variant with its own price, barcode and
    stock. Shops and pharmacies with the Variants module.
--}}
@unlessrestaurant
@module('variants')
@if ($menuItem->parent_id)
    <div class="bg-white shadow rounded-lg p-4 text-sm">
        {{ __('This is a variant (:label) of', ['label' => $menuItem->variantLabel()]) }}
        <a href="{{ route('dashboard.menu-items.edit', $menuItem->parent_id) }}#variants" class="font-semibold text-indigo-600 hover:underline">{{ $menuItem->parent?->name }}</a>.
    </div>
@else
    @php
        $options = collect($menuItem->variant_attributes ?? [])->map(fn ($values, $name) => ['name' => $name, 'values' => implode(', ', $values)])->values()->all();
        while (count($options) < 3) { $options[] = ['name' => '', 'values' => '']; }
        $variants = $menuItem->variants()->get();
        $cedis = fn (int $p) => number_format($p / 100, 2, '.', '');
    @endphp
    <div id="variants" class="bg-white shadow rounded-lg p-6 space-y-4">
        <div>
            <h3 class="font-semibold text-gray-800">{{ __('Sizes and colours') }}</h3>
            <p class="text-xs text-gray-500 mt-1">{{ __('If this comes in sizes, colours or styles, list them. Each combination becomes its own item with its own price, barcode and stock; this one is then never sold itself.') }}</p>
        </div>
        <form method="POST" action="{{ route('dashboard.menu-items.variants.options', $menuItem) }}" class="space-y-2">
            @csrf
            @foreach ($options as $i => $option)
                <div class="grid grid-cols-3 gap-2">
                    <input name="options[{{ $i }}][name]" value="{{ old("options.$i.name", $option['name']) }}" maxlength="30" placeholder="{{ [__('e.g. Size'), __('e.g. Colour'), __('e.g. Style')][$i] }}" class="rounded-md border-gray-300 text-sm">
                    <input name="options[{{ $i }}][values]" value="{{ old("options.$i.values", $option['values']) }}" maxlength="500" placeholder="{{ [__('S, M, L, XL'), __('Black, White'), ''][$i] }}" class="col-span-2 rounded-md border-gray-300 text-sm">
                </div>
            @endforeach
            <x-input-error :messages="$errors->get('variant_attributes')" />
            <button class="px-3 py-2 bg-gray-800 text-white text-xs font-semibold rounded-md hover:bg-gray-900">{{ $variants->isEmpty() ? __('Make the variants') : __('Save options') }}</button>
            @if ($variants->isNotEmpty())<p class="text-xs text-gray-500">{{ __('A choice you remove switches its variant off; its sales and stock history stay.') }}</p>@endif
        </form>

        @if ($variants->isNotEmpty())
            <table class="w-full text-sm">
                <thead class="text-left text-gray-500 border-b border-gray-100"><tr><th class="py-2 font-medium">{{ __('Variant') }}</th><th class="py-2 font-medium">{{ __('Price (GH₵)') }}</th><th class="py-2 font-medium">{{ __('Barcode') }}</th><th class="py-2 font-medium">{{ __('SKU') }}</th><th class="py-2 font-medium">{{ __('Sold') }}</th><th></th></tr></thead>
                <tbody class="divide-y divide-gray-100">
                    @foreach ($variants as $variant)
                        <tr class="{{ $variant->is_active ? '' : 'opacity-50' }}">
                            <td class="py-2 pr-2"><a href="{{ route('dashboard.menu-items.edit', $variant) }}" class="hover:underline">{{ $variant->variantLabel() }}</a></td>
                            <td colspan="5">
                                <form method="POST" action="{{ route('dashboard.menu-items.variants.update', [$menuItem, $variant]) }}" class="grid grid-cols-5 gap-2 items-center">
                                    @csrf @method('PUT')
                                    <input name="price" type="number" step="0.01" min="0.01" value="{{ $cedis($variant->base_price) }}" class="rounded-md border-gray-300 text-sm">
                                    <input name="barcode" value="{{ $variant->barcode }}" maxlength="64" inputmode="numeric" class="rounded-md border-gray-300 text-sm font-mono">
                                    <input name="sku" value="{{ $variant->sku }}" maxlength="64" class="rounded-md border-gray-300 text-sm font-mono">
                                    <label class="flex items-center gap-1 text-xs"><input type="checkbox" data-switch name="is_active" value="1" @checked($variant->is_active) class="rounded border-gray-300"> {{ __('On sale') }}</label>
                                    <button class="text-xs text-indigo-600 hover:underline text-left">{{ __('Save') }}</button>
                                </form>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            @foreach (['variant.sku', 'variant.barcode'] as $field)@error($field)<p class="text-sm text-red-600">{{ $message }}</p>@enderror @endforeach
        @endif
    </div>
@endif
@endmodule
@endrestaurant
