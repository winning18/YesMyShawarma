{{-- A printable statement (R10): the business, the account, the lines. --}}
@php $money = fn (int $p) => ($p < 0 ? '-' : '').'GH₵'.number_format(abs($p) / 100, 2); @endphp
<!doctype html>
<html lang="en"><head><meta charset="utf-8"><title>{{ __('Statement') }} · {{ $account->displayName() }}</title>
@vite(['resources/css/app.css'])
<style>@media print { .no-print { display: none } } body { background: #fff }</style></head>
<body class="p-8 text-gray-900" onload="window.print()">
    <div class="max-w-3xl mx-auto space-y-4">
        <div class="flex justify-between"><div><h1 class="text-xl font-bold">{{ config('app.name') }}</h1><p class="text-sm">{{ __('Account statement') }}</p></div>
            <div class="text-right text-sm"><p class="font-semibold">{{ $account->displayName() }}</p><p>{{ $account->customer?->phone }}</p><p>{{ $from->format('j M Y') }} – {{ $to->format('j M Y') }}</p></div></div>
        @include('dashboard.credit.partials.statement')
        <p class="text-sm">{{ __('Amount due: :amount', ['amount' => $money(max(0, $statement['closing']))]) }}</p>
    </div>
</body></html>
