{{--
    Pack sizes (R2, 2026-11-27; ProductPackController): a pharmacy's or
    shop's product sold by the strip, box or crate too, each with its own
    price and barcode. Not for a restaurant.

    One Save all for every pack, new ones included (owner, 2026-11-30;
    ProductCatalogService::savePacks()). Price warnings (PackPriceCheck)
    show under each pack and never stop a save.
--}}
@unlessrestaurant
@php
    $cedis = fn (?int $pesewas) => $pesewas === null ? '' : number_format($pesewas / 100, 2, '.', '');
    $unit = $menuItem->unit_name ?: __('unit');
    $check = app(\App\Services\Menu\PackPriceCheck::class);
    // After a mistake, the rows come back as they were typed.
    $rows = old('packs') ?? $menuItem->packs->map(fn ($p) => ['id' => $p->id, 'name' => $p->name, 'units' => $p->units, 'price' => $cedis($p->getRawOriginal('price')), 'online_price' => $cedis($p->getRawOriginal('online_price')), 'cost_price' => $cedis($p->cost_price), 'barcode' => $p->barcode])->all();
    $rows = array_values($rows);
    $packsById = $menuItem->packs->keyBy('id');
    $field = fn (int $i, string $f) => $errors->has("packs.$i.$f") ? 'border-red-600 ring-1 ring-red-600' : 'border-gray-300';
@endphp
<div id="packs" class="bg-white shadow rounded-lg p-6 space-y-4"
    x-data="{ added: {{ $rows === [] ? 1 : 0 }} }">
    <div>
        <h3 class="font-semibold text-gray-800">{{ __('Pack sizes') }}</h3>
        <p class="text-xs text-gray-500 mt-1">{{ __('If you also sell this by the strip, box or crate, add each pack with its own price and barcode. The price above is for one :unit.', ['unit' => $unit]) }}</p>
    </div>

    @if (session('pack_warnings'))
        <p class="text-sm bg-amber-50 text-amber-800 rounded-md px-3 py-2">{{ trans_choice('{1} Saved, but 1 price needs a look: see the ⚠ below.|[2,*] Saved, but :count prices need a look: see the ⚠ below.', count(session('pack_warnings'))) }}</p>
    @endif

    <form method="POST" action="{{ route('dashboard.menu-items.packs.save-all', $menuItem) }}" class="space-y-3">
        @csrf
        @method('PUT')
        @foreach ($rows as $i => $row)
            @php $pack = isset($row['id']) && $row['id'] ? $packsById[(int) $row['id']] ?? null : null; @endphp
            <div class="border-b border-gray-100 pb-3">
                <input type="hidden" name="packs[{{ $i }}][id]" value="{{ $row['id'] ?? '' }}">
                @include('dashboard.menu-items.partials.pack-fields', ['i' => $i, 'row' => $row])
                @if ($pack && ! $errors->any())
                    @foreach ($check->warnings($menuItem, $pack->name, $pack->units, $pack->price, $pack->cost_price) as $warning)
                        <p class="mt-1 text-xs text-amber-800">⚠ {{ $warning }}</p>
                    @endforeach
                @endif
                @if ($pack)
                    <button type="submit" form="remove-pack-{{ $pack->id }}" class="mt-1 text-xs text-red-600 hover:underline">{{ __('Remove :name', ['name' => $pack->name]) }}</button>
                @endif
            </div>
        @endforeach

        {{-- New packs: as many empty rows as wanted; an empty one is skipped. --}}
        @php $next = count($rows); @endphp
        <template x-for="n in added" :key="n">
            <div class="border-b border-gray-100 pb-3">
                @include('dashboard.menu-items.partials.pack-fields', ['i' => null, 'row' => [], 'next' => $next])
            </div>
        </template>

        <div class="flex flex-wrap items-center gap-3">
            <button type="button" @click="added++" class="px-3 py-2 border border-gray-300 text-xs font-semibold rounded-md hover:bg-gray-50">{{ __('+ Add a pack') }}</button>
            <button type="submit" class="px-4 py-2 bg-gray-800 text-white text-xs font-semibold rounded-md hover:bg-gray-900">{{ __('Save all packs') }}</button>
        </div>
    </form>

    @foreach ($menuItem->packs as $pack)
        <form id="remove-pack-{{ $pack->id }}" method="POST" action="{{ route('dashboard.menu-items.packs.destroy', [$menuItem, $pack]) }}" class="hidden" onsubmit="return confirm(@js(__('Remove :name?', ['name' => $pack->name])))">
            @csrf
            @method('DELETE')
        </form>
    @endforeach
</div>
@endrestaurant
