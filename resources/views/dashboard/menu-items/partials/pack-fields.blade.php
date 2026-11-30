{{--
    One pack's boxes (packs.blade.php). $i is its row number; null for a new
    row added in the browser, whose number is $next + n (Alpine).
--}}
@php
    $row = $row ?? [];
    $isNew = $i === null;
    $n = fn (string $f) => $isNew ? ':name="`packs[${'.($next ?? 0).' + n}]['.$f.']`"' : 'name="packs['.$i.']['.$f.']"';
    $id = fn (string $f) => $isNew ? ':id="`pack-new-${n}-'.$f.'`"' : 'id="pack-'.$i.'-'.$f.'"';
    $for = fn (string $f) => $isNew ? ':for="`pack-new-${n}-'.$f.'`"' : 'for="pack-'.$i.'-'.$f.'"';
    $bad = fn (string $f) => ! $isNew && $errors->has("packs.$i.$f") ? 'border-red-600 ring-1 ring-red-600' : 'border-gray-300';
    $val = fn (string $f) => $isNew ? '' : e((string) ($row[$f] ?? ''));
@endphp
<div class="grid grid-cols-2 md:grid-cols-[minmax(12rem,2fr)_minmax(6rem,1fr)_minmax(7rem,1fr)_minmax(7rem,1fr)_minmax(7rem,1fr)_minmax(10rem,1.5fr)] gap-3 items-end">
    <div class="col-span-2 md:col-span-1">
        <label {!! $for('name') !!} class="block text-xs font-medium text-gray-500">{{ __('Pack name') }} <span class="text-red-600">*</span></label>
        <input {!! $id('name') !!} {!! $n('name') !!} value="{{ $val('name') }}" maxlength="60" placeholder="{{ __('e.g. Strip of 10') }}" class="mt-1 block w-full rounded-md text-sm {{ $bad('name') }}">
    </div>
    <div>
        <label {!! $for('units') !!} class="block text-xs font-medium text-gray-500">{{ __('Units in it') }} <span class="text-red-600">*</span></label>
        <input {!! $id('units') !!} {!! $n('units') !!} type="number" min="1" value="{{ $val('units') }}" class="mt-1 block w-full rounded-md text-sm {{ $bad('units') }}">
    </div>
    <div>
        <label {!! $for('price') !!} class="block text-xs font-medium text-gray-500">{{ __('Price (GH₵)') }} <span class="text-red-600">*</span></label>
        <input {!! $id('price') !!} {!! $n('price') !!} type="number" step="0.01" min="0.01" value="{{ $val('price') }}" class="mt-1 block w-full rounded-md text-sm {{ $bad('price') }}">
    </div>
    <div>
        <label {!! $for('cost_price') !!} class="block text-xs font-medium text-gray-500">{{ __('Cost (GH₵)') }}</label>
        <input {!! $id('cost_price') !!} {!! $n('cost_price') !!} type="number" step="0.01" min="0" value="{{ $val('cost_price') }}" class="mt-1 block w-full rounded-md text-sm {{ $bad('cost_price') }}">
    </div>
    @module('website')
    <div>
        <label {!! $for('online_price') !!} class="block text-xs font-medium text-gray-500">{{ __('Online (GH₵)') }}</label>
        <input {!! $id('online_price') !!} {!! $n('online_price') !!} type="number" step="0.01" min="0.01" value="{{ $val('online_price') }}" placeholder="{{ __('Same') }}" class="mt-1 block w-full rounded-md text-sm {{ $bad('online_price') }}">
    </div>
    @endmodule
    <div class="col-span-2 md:col-span-1">
        <label {!! $for('barcode') !!} class="block text-xs font-medium text-gray-500">{{ __('Barcode') }}</label>
        <input {!! $id('barcode') !!} {!! $n('barcode') !!} value="{{ $val('barcode') }}" maxlength="64" inputmode="numeric" class="mt-1 block w-full rounded-md text-sm font-mono {{ $bad('barcode') }}">
    </div>
</div>
@unless ($isNew)
    @foreach (['name', 'units', 'price', 'online_price', 'cost_price', 'barcode'] as $f)
        @error("packs.$i.$f")<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
    @endforeach
@endunless
