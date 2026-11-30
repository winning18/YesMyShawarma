{{-- A product kept with expiry dates (owner, 2026-11-30; BatchService::tracks()): a small "Expiry" tag beside its name. --}}
<span {{ $attributes->merge(['class' => 'inline-block align-middle ml-1 text-[11px] leading-4 font-semibold px-1.5 rounded bg-amber-100 text-amber-800']) }} title="{{ __('Has expiry date: kept in batches with their expiry dates') }}">{{ __('Expiry') }}</span>
