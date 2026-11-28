{{-- A credit account's statement lines (R10): shared by the page and its printout. --}}
<div class="bg-white shadow rounded-lg overflow-x-auto">
    <table class="w-full text-sm">
        <thead class="text-left text-gray-500 border-b border-gray-100"><tr><th class="px-4 py-2 font-medium">{{ __('Date') }}</th><th class="px-4 py-2 font-medium">{{ __('What') }}</th><th class="px-4 py-2 font-medium">{{ __('Reference') }}</th><th class="px-4 py-2 font-medium text-right">{{ __('Charged') }}</th><th class="px-4 py-2 font-medium text-right">{{ __('Paid / credited') }}</th><th class="px-4 py-2 font-medium text-right">{{ __('Balance') }}</th></tr></thead>
        <tbody class="divide-y divide-gray-100">
            <tr class="bg-gray-50"><td class="px-4 py-2" colspan="5">{{ __('Balance at :date', ['date' => $from->format('j M Y')]) }}</td><td class="px-4 py-2 text-right font-semibold">{{ $money($statement['opening']) }}</td></tr>
            @php $running = $statement['opening']; @endphp
            @foreach ($statement['entries'] as $e)
                @php $running += $e->amount; @endphp
                <tr>
                    <td class="px-4 py-2 whitespace-nowrap">{{ $e->created_at->timezone('Africa/Accra')->format('j M Y') }}</td>
                    <td class="px-4 py-2">{{ ['sale' => __('Sale on account'), 'payment' => __('Payment'), 'refund' => __('Return'), 'adjustment' => __('Adjustment')][$e->type] ?? $e->type }}@if ($e->method) ({{ $e->method }})@endif @if ($e->note)<span class="text-xs text-gray-500"> · {{ $e->note }}</span>@endif</td>
                    <td class="px-4 py-2 font-mono text-xs">{{ $e->order?->reference ?? $e->reference }}</td>
                    <td class="px-4 py-2 text-right tabular-nums">{{ $e->amount > 0 ? $money($e->amount) : '' }}</td>
                    <td class="px-4 py-2 text-right tabular-nums">{{ $e->amount < 0 ? $money(-$e->amount) : '' }}</td>
                    <td class="px-4 py-2 text-right tabular-nums">{{ $money($running) }}</td>
                </tr>
            @endforeach
            <tr class="bg-gray-50 font-semibold"><td class="px-4 py-2" colspan="5">{{ __('Balance at :date', ['date' => $to->format('j M Y')]) }}</td><td class="px-4 py-2 text-right">{{ $money($statement['closing']) }}</td></tr>
        </tbody>
    </table>
</div>
