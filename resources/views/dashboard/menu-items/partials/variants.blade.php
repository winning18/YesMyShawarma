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
            @php
                // After a mistake, the rows come back as typed.
                $typed = old('variants', []);
                $rowData = $variants->map(fn ($v) => [
                    'id' => $v->id,
                    'values' => $v->variant_values ?? [],
                    'price' => $typed[$v->id]['price'] ?? $cedis($v->base_price),
                    'cost' => $typed[$v->id]['cost_price'] ?? ($v->cost_price === null ? '' : $cedis($v->cost_price)),
                ])->values();
                $choices = collect($menuItem->variant_attributes ?? []);
                $bad = fn ($id, $f) => $errors->has("variants.$id.$f") ? 'border-red-600 ring-1 ring-red-600' : 'border-gray-300';
            @endphp
            {{--
                Change prices (owner, 2026-11-30): price or cost, for every row or one
                choice (Size = XL), set to / add / change by %. It fills the boxes
                below; nothing is saved until Save all.
            --}}
            <div x-data="variantPrices(@js($rowData))" class="space-y-3">
                <fieldset class="rounded-md border border-gray-200 p-3 space-y-2">
                    <legend class="px-1 text-sm font-semibold text-gray-800">{{ __('Change prices') }}</legend>
                    <div class="flex flex-wrap items-end gap-2 text-sm">
                        <label class="block text-xs text-gray-600">{{ __('Change') }}
                            <select x-model="target" class="block rounded-md border-gray-300 text-sm">
                                <option value="price">{{ __('Price') }}</option>
                                <option value="cost">{{ __('Cost') }}</option>
                            </select>
                        </label>
                        <label class="block text-xs text-gray-600">{{ __('For') }}
                            <select x-model="which" class="block rounded-md border-gray-300 text-sm">
                                <option value="">{{ __('Every variant') }}</option>
                                @foreach ($choices as $option => $values)
                                    @foreach ($values as $value)
                                        <option value="{{ $option }}={{ $value }}">{{ $option }} = {{ $value }}</option>
                                    @endforeach
                                @endforeach
                            </select>
                        </label>
                        <label class="block text-xs text-gray-600">{{ __('How') }}
                            <select x-model="how" class="block rounded-md border-gray-300 text-sm">
                                <option value="set">{{ __('Set to GH₵') }}</option>
                                <option value="add">{{ __('Add GH₵ (minus to take off)') }}</option>
                                <option value="percent">{{ __('Change by % (minus to lower)') }}</option>
                            </select>
                        </label>
                        <label class="block text-xs text-gray-600">{{ __('Amount') }}
                            <input type="number" step="0.01" x-model="amount" class="block w-28 rounded-md border-gray-300 text-sm" :placeholder="how === 'percent' ? '10' : '130.00'">
                        </label>
                        <button type="button" @click="apply()" class="px-3 py-2 border border-gray-300 text-xs font-semibold rounded-md hover:bg-gray-50">{{ __('Apply to the boxes') }}</button>
                    </div>
                    <p class="text-xs" :class="error ? 'text-red-600' : 'text-gray-500'" x-text="message || @js(__('Fills the boxes below so you can check them. Nothing is saved until you press Save all. Percentages round to the nearest 50 pesewas.'))"></p>
                </fieldset>

                <form method="POST" action="{{ route('dashboard.menu-items.variants.save-all', $menuItem) }}" class="space-y-3">
                    @csrf
                    @method('PUT')
                    <div class="overflow-x-auto">
                        <table class="w-full text-sm">
                            <thead class="text-left text-gray-500 border-b border-gray-100"><tr>
                                <th class="py-2 pr-2 font-medium">{{ __('Variant') }}</th>
                                <th class="py-2 pr-2 font-medium">{{ __('Price (GH₵)') }}</th>
                                <th class="py-2 pr-2 font-medium">{{ __('Cost (GH₵)') }}</th>
                                <th class="py-2 pr-2 font-medium">{{ __('Barcode') }}</th>
                                <th class="py-2 pr-2 font-medium">{{ __('SKU') }}</th>
                                <th class="py-2 font-medium">{{ __('Sold') }}</th>
                            </tr></thead>
                            <tbody class="divide-y divide-gray-100">
                                @foreach ($variants as $k => $variant)
                                    <tr class="{{ $variant->is_active ? '' : 'opacity-50' }}">
                                        <td class="py-2 pr-2 whitespace-nowrap"><a href="{{ route('dashboard.menu-items.edit', $variant) }}" class="hover:underline">{{ $variant->variantLabel() }}</a></td>
                                        <td class="py-2 pr-2"><input name="variants[{{ $variant->id }}][price]" x-model="rows[{{ $k }}].price" :class="rows[{{ $k }}].changed.price ? 'bg-amber-50' : ''" type="number" step="0.01" min="0.01" aria-label="{{ __('Price of :v', ['v' => $variant->variantLabel()]) }}" class="w-28 rounded-md text-sm {{ $bad($variant->id, 'price') }}"></td>
                                        <td class="py-2 pr-2"><input name="variants[{{ $variant->id }}][cost_price]" x-model="rows[{{ $k }}].cost" :class="rows[{{ $k }}].changed.cost ? 'bg-amber-50' : ''" type="number" step="0.01" min="0" aria-label="{{ __('Cost of :v', ['v' => $variant->variantLabel()]) }}" class="w-28 rounded-md text-sm {{ $bad($variant->id, 'cost_price') }}"></td>
                                        <td class="py-2 pr-2"><input name="variants[{{ $variant->id }}][barcode]" value="{{ old("variants.{$variant->id}.barcode", $variant->barcode) }}" maxlength="64" inputmode="numeric" aria-label="{{ __('Barcode of :v', ['v' => $variant->variantLabel()]) }}" class="w-40 rounded-md text-sm font-mono {{ $bad($variant->id, 'barcode') }}"></td>
                                        <td class="py-2 pr-2"><input name="variants[{{ $variant->id }}][sku]" value="{{ old("variants.{$variant->id}.sku", $variant->sku) }}" maxlength="64" aria-label="{{ __('SKU of :v', ['v' => $variant->variantLabel()]) }}" class="w-36 rounded-md text-sm font-mono {{ $bad($variant->id, 'sku') }}"></td>
                                        <td class="py-2">
                                            <input type="hidden" name="variants[{{ $variant->id }}][is_active]" value="0">
                                            <label class="flex items-center gap-1 text-xs whitespace-nowrap"><input type="checkbox" data-switch name="variants[{{ $variant->id }}][is_active]" value="1" @checked(old("variants.{$variant->id}.is_active", $variant->is_active)) class="rounded border-gray-300"> {{ __('On sale') }}</label>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    @foreach ($errors->getMessages() as $key => $messages)
                        @if (str_starts_with($key, 'variants.'))<p class="text-sm text-red-600">{{ $messages[0] }}</p>@endif
                    @endforeach
                    <button type="submit" class="px-4 py-2 bg-gray-800 text-white text-xs font-semibold rounded-md hover:bg-gray-900">{{ __('Save all variants') }}</button>
                </form>
            </div>

            @once
            <script>
                function variantPrices(rows) {
                    return {
                        rows: rows.map(r => ({ ...r, changed: { price: false, cost: false } })),
                        target: 'price', which: '', how: 'set', amount: '', message: '', error: false,
                        apply() {
                            const amount = parseFloat(this.amount);
                            if (Number.isNaN(amount)) { this.error = true; this.message = @js(__('Enter an amount first, e.g. 130.00, 30 or 10.')); return; }
                            const [option, value] = this.which ? this.which.split('=') : [null, null];
                            let count = 0, bad = 0;
                            this.rows.forEach(row => {
                                if (option && row.values[option] !== value) return;
                                const now = parseFloat(row[this.target]);
                                let next;
                                if (this.how === 'set') next = amount;
                                else if (Number.isNaN(now)) { bad++; return; }
                                else if (this.how === 'add') next = now + amount;
                                else next = Math.round(now * (1 + amount / 100) * 2) / 2;
                                if (next < (this.target === 'price' ? 0.01 : 0)) { bad++; return; }
                                row[this.target] = next.toFixed(2);
                                row.changed[this.target] = true;
                                count++;
                            });
                            this.error = count === 0;
                            this.message = count === 0
                                ? @js(__('Nothing changed: no variant matches, or the result would be below 0.'))
                                : @js(__(':count boxes changed (shaded). Check them, then press Save all variants.')).replace(':count', count)
                                  + (bad ? ' ' + @js(__(':bad skipped: no amount to start from, or it would go below 0.')).replace(':bad', bad) : '');
                        },
                    };
                }
            </script>
            @endonce
        @endif
    </div>
@endif
@endmodule
@endrestaurant
