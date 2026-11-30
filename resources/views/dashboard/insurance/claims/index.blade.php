{{-- Claims (R6): what each scheme owes, and the month's claims at this branch. --}}
@php $money = fn (int $p) => 'GH₵'.number_format($p / 100, 2); @endphp
<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-wrap justify-between items-center gap-3">
            <div>
                <h2 class="font-semibold text-xl text-gray-800 leading-tight">{{ __('Claims') }}</h2>
                <p class="text-sm text-gray-500">{{ $branch->name }}</p>
                <div class="mt-2"><x-branch-switcher /></div>
            </div>
            <a href="{{ route('dashboard.insurance.payers.index') }}" class="px-3 py-1.5 border border-gray-300 text-sm font-semibold rounded-md hover:bg-gray-50">{{ __('Schemes and prices') }}</a>
        </div>
    </x-slot>
    <div class="max-w-screen-2xl mx-auto py-8 px-4 lg:px-8 space-y-6">
        @include('dashboard.inventory.partials.flash')

        <section class="space-y-2">
            <h3 class="font-semibold text-gray-800">{{ __('Still owed') }}</h3>
            <div class="bg-white shadow rounded-lg overflow-x-auto">
                <table class="w-full text-sm">
                    <thead class="text-left text-gray-500 border-b border-gray-100"><tr><th class="px-4 py-2 font-medium">{{ __('Scheme') }}</th><th class="px-4 py-2 font-medium text-right">{{ __('Claims') }}</th><th class="px-4 py-2 font-medium text-right">{{ __('Claimed') }}</th><th class="px-4 py-2 font-medium text-right">{{ __('Paid') }}</th><th class="px-4 py-2 font-medium text-right">{{ __('Owed') }}</th></tr></thead>
                    <tbody class="divide-y divide-gray-100">
                        @forelse ($owed as $row)
                            <tr><td class="px-4 py-2">{{ $row->payer }}</td><td class="px-4 py-2 text-right">{{ $row->claims }}</td><td class="px-4 py-2 text-right">{{ $money($row->claimed) }}</td><td class="px-4 py-2 text-right">{{ $money($row->paid) }}</td><td class="px-4 py-2 text-right font-semibold">{{ $money($row->owed) }}</td></tr>
                        @empty
                            <tr><td colspan="5" class="px-4 py-6 text-center text-gray-500">{{ __('Nothing is owed.') }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>

        <form method="GET" class="flex flex-wrap items-end gap-3 text-sm">
            <label>{{ __('Month') }} <input type="month" name="month" value="{{ $month }}" class="block rounded-md border-gray-300 text-sm"></label>
            <label>{{ __('Scheme') }}
                <select name="payer" class="block rounded-md border-gray-300 text-sm"><option value="">{{ __('All') }}</option>@foreach ($payers as $p)<option value="{{ $p->id }}" @selected((int) request('payer') === $p->id)>{{ $p->name }}</option>@endforeach</select>
            </label>
            <label>{{ __('Status') }}
                <select name="status" class="block rounded-md border-gray-300 text-sm"><option value="">{{ __('All') }}</option>@foreach (\App\Models\Claim::STATUSES as $k => $l)<option value="{{ $k }}" @selected(request('status') === $k)>{{ __($l) }}</option>@endforeach</select>
            </label>
            <button class="px-3 py-2 bg-gray-800 text-white font-semibold rounded-md">{{ __('Show') }}</button>
            @if (request('payer'))
                <a href="{{ route('dashboard.insurance.claims.export', ['payer' => request('payer'), 'month' => $month]) }}" class="px-3 py-2 border border-gray-300 font-semibold rounded-md">{{ __('Export this scheme\'s month (CSV)') }}</a>
            @endif
        </form>

        <form method="POST" action="{{ route('dashboard.insurance.claims.submit') }}" class="space-y-2">
            @csrf
            <div class="bg-white shadow rounded-lg overflow-x-auto">
                <table class="w-full text-sm">
                    <thead class="text-left text-gray-500 border-b border-gray-100"><tr><th class="px-3 py-2"></th><th class="px-3 py-2 font-medium">{{ __('Sale') }}</th><th class="px-3 py-2 font-medium">{{ __('Scheme') }}</th><th class="px-3 py-2 font-medium">{{ __('Member') }}</th><th class="px-3 py-2 font-medium">{{ __('Status') }}</th><th class="px-3 py-2 font-medium text-right">{{ __('Claimed') }}</th><th class="px-3 py-2 font-medium text-right">{{ __('Owed') }}</th></tr></thead>
                    <tbody class="divide-y divide-gray-100">
                        @forelse ($claims as $claim)
                            <tr>
                                <td class="px-3 py-2">@if ($claim->status === 'to_submit')<input type="checkbox" name="claims[]" value="{{ $claim->id }}" class="rounded border-gray-300">@endif</td>
                                <td class="px-3 py-2"><a href="{{ route('dashboard.insurance.claims.show', $claim) }}" class="font-mono font-semibold text-indigo-700 hover:underline">{{ $claim->order?->reference }}</a> <span class="text-xs text-gray-500">{{ $claim->created_at->timezone('Africa/Accra')->format('j M') }}</span></td>
                                <td class="px-3 py-2">{{ $claim->payer?->name }}</td>
                                <td class="px-3 py-2">{{ $claim->member_name }} <span class="text-xs text-gray-500">{{ $claim->member_number }}</span></td>
                                <td class="px-3 py-2">{{ __(\App\Models\Claim::STATUSES[$claim->status]) }}</td>
                                <td class="px-3 py-2 text-right tabular-nums">{{ $money($claim->amount) }}</td>
                                <td class="px-3 py-2 text-right tabular-nums">{{ $money($claim->owed()) }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="7" class="px-3 py-10 text-center text-gray-500">{{ __('No claims this month.') }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @if ($claims->where('status', 'to_submit')->isNotEmpty())
                <button class="px-3 py-2 border border-gray-300 text-sm font-semibold rounded-md hover:bg-gray-50">{{ __('Mark ticked claims as submitted') }}</button>
            @endif
        </form>
        {{ $claims->links() }}
    </div>
</x-app-layout>
