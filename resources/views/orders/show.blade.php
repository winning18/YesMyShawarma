<x-app-layout>
    <x-slot name="header">
        <div class="flex items-center justify-between">
            <div>
                <a href="{{ route('dashboard.orders.history', ['channel' => $order->channel]) }}" class="text-sm text-gray-500 hover:text-gray-700">
                    &larr; {{ __('Back to :channel order history', ['channel' => strtoupper($order->channel)]) }}
                </a>
                <h2 class="font-semibold text-xl text-gray-800 leading-tight mt-1">{{ $order->reference }}</h2>
            </div>
            @php
                $badgeClass = match (true) {
                    $order->status === 'delivered' => 'bg-green-50 text-green-700',
                    in_array($order->status, ['cancelled', 'rejected', 'failed', 'abandoned', 'refunded'], true) => 'bg-red-50 text-red-700',
                    default => 'bg-gray-100 text-gray-600',
                };
            @endphp
            <div class="flex items-center gap-3">
                {{-- Step 8a: print or reprint, when the branch has printers. --}}
                @if (app(\App\Services\Printing\PrinterService::class)->hasPrinters($order->branch_id))
                    <button type="button" onclick="window.expressReprint({{ $order->id }}, 'receipt')" class="px-3 py-1.5 text-sm font-semibold border border-gray-300 rounded-md hover:bg-gray-50">{{ __('Print receipt') }}</button>
                    @restaurant<button type="button" onclick="window.expressReprint({{ $order->id }}, 'kitchen')" class="px-3 py-1.5 text-sm font-semibold border border-gray-300 rounded-md hover:bg-gray-50">{{ __('Print kitchen ticket') }}</button>@endrestaurant
                @endif
                <span class="text-sm font-medium px-3 py-1.5 rounded-md capitalize {{ $badgeClass }}">{{ str_replace('_', ' ', $order->status) }}</span>
            </div>
        </div>
    </x-slot>

    <div class="py-8">
        <div class="max-w-screen-2xl mx-auto sm:px-6 lg:px-8 space-y-6">
            @if (session('status'))
                <div class="rounded-md bg-green-50 text-green-700 text-sm px-4 py-2">{{ session('status') }}</div>
            @endif

            <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
            <div class="lg:col-span-2 space-y-6">
                {{-- Items --}}
                <div class="bg-white shadow rounded-lg p-4">
                    <h3 class="font-semibold text-gray-800 mb-3">{{ __('Items') }}</h3>
                    <ul class="text-sm space-y-3">
                        @foreach ($order->items as $item)
                            <li>
                                <div class="flex justify-between">
                                    <span class="text-gray-800">{{ $item->quantity }}x {{ $item->name_snapshot }}</span>
                                    <span class="text-gray-800">GH₵{{ number_format($item->line_total / 100, 2) }}</span>
                                </div>
                                @foreach ($item->options as $option)
                                    <div class="flex justify-between text-gray-500 pl-4">
                                        <span>{{ $option->name_snapshot }}@if ($option->quantity > 1) x{{ $option->quantity }}@endif</span>
                                        <span>+GH₵{{ number_format($option->price_delta_snapshot * $option->quantity / 100, 2) }}</span>
                                    </div>
                                @endforeach
                                @if ($item->notes)
                                    <p class="text-xs text-gray-500 pl-4 italic">{{ $item->notes }}</p>
                                @endif
                            </li>
                        @endforeach
                    </ul>

                    @if ($freebie = $order->complimentary)
                        <div class="mt-4 rounded-md bg-amber-50 border border-amber-200 px-3 py-2 text-sm text-amber-900">
                            <p class="font-semibold">{{ __('Freebie for :who', ['who' => $freebie->recipientLabel()]) }} · {{ __(\Illuminate\Support\Str::headline($freebie->status)) }}</p>
                            <p>{{ __('Reason: :reason', ['reason' => $freebie->reason]) }} · {{ __('Given by :name', ['name' => $freebie->recordedBy?->name]) }}</p>
                            @if ($freebie->reviewedBy && $freebie->status !== 'pending')
                                <p class="text-xs">{{ __(':status by :name', ['status' => \Illuminate\Support\Str::headline($freebie->status), 'name' => $freebie->reviewedBy->name]) }}@if ($freebie->review_note) · {{ $freebie->review_note }} @endif</p>
                            @endif
                        </div>
                    @endif
                    @if ($order->source === \App\Models\Order::SOURCE_WHATSAPP)
                        <p class="mt-4 text-xs font-semibold text-green-700">{{ __('WhatsApp group order') }}</p>
                    @endif

                    <div class="border-t border-gray-100 mt-4 pt-4 text-sm space-y-2">
                        <div class="flex justify-between">
                            <span class="text-gray-500">{{ __('Subtotal') }}</span>
                            <span class="text-gray-800">GH₵{{ number_format($order->subtotal / 100, 2) }}</span>
                        </div>
                        @if ($order->discount_total > 0)
                            <div class="flex justify-between">
                                <span class="text-gray-500">
                                    @if ($order->payment_method === \App\Models\Order::COMPLIMENTARY)
                                        {{ __('Freebie') }}
                                    @elseif ($order->source === \App\Models\Order::SOURCE_WHATSAPP && ! $order->promotion)
                                        {{ __('WhatsApp reward') }}
                                    @else
                                        {{ __('Discount') }}{{ $order->promotion ? ' ('.$order->promotion->code.')' : '' }}
                                    @endif
                                </span>
                                <span class="text-gray-800">-GH₵{{ number_format($order->discount_total / 100, 2) }}</span>
                            </div>
                        @endif
                        @if ($order->fulfilment_type === 'delivery')
                            <div class="flex justify-between">
                                <span class="text-gray-500">{{ __('Delivery fee') }}</span>
                                <span class="text-gray-800">{{ $order->delivery_fee > 0 ? 'GH₵'.number_format($order->delivery_fee / 100, 2) : __('Not yet priced') }}</span>
                            </div>
                        @endif
                        @include('partials.order-taxes', ['order' => $order, 'position' => 'before', 'labelClass' => 'text-gray-500'])
                        <div class="flex justify-between font-semibold border-t border-gray-100 pt-2">
                            <span>{{ __('Total') }}</span>
                            <span>GH₵{{ number_format($order->total / 100, 2) }}</span>
                        </div>
                        @include('partials.order-taxes', ['order' => $order, 'position' => 'after'])
                    </div>
                </div>

                {{-- Delivery details --}}
                @if ($order->fulfilment_type === 'delivery' && $order->delivery_address_snapshot)
                    <div class="bg-white shadow rounded-lg p-4">
                        <h3 class="font-semibold text-gray-800 mb-3">{{ __('Delivery') }}</h3>
                        <dl class="text-sm space-y-2">
                            <div class="flex justify-between">
                                <dt class="text-gray-500">{{ __('Area') }}</dt>
                                <dd class="text-gray-800">{{ $order->delivery_address_snapshot['area_name'] ?? 'N/A' }}</dd>
                            </div>
                            <div class="flex justify-between">
                                <dt class="text-gray-500">{{ __('Landmark') }}</dt>
                                <dd class="text-gray-800">{{ $order->delivery_address_snapshot['landmark'] ?? 'N/A' }}</dd>
                            </div>
                            @if (! empty($order->delivery_address_snapshot['ghanapost_code']))
                                <div class="flex justify-between">
                                    <dt class="text-gray-500">{{ __('GhanaPost GPS code') }}</dt>
                                    <dd class="text-gray-800">{{ $order->delivery_address_snapshot['ghanapost_code'] }}</dd>
                                </div>
                            @endif
                            <div class="flex justify-between">
                                <dt class="text-gray-500">{{ __('Rider') }}</dt>
                                <dd class="text-gray-800">{{ $order->rider->name ?? __('Not yet assigned') }}</dd>
                            </div>
                        </dl>
                    </div>
                @endif

                @if ($order->instructions)
                    <div class="bg-white shadow rounded-lg p-4">
                        <h3 class="font-semibold text-gray-800 mb-2">{{ __('Instructions') }}</h3>
                        <p class="text-sm text-gray-600">{{ $order->instructions }}</p>
                    </div>
                @endif

                {{-- A pharmacy sale's prescription (R5): health data, managers and the owner only. --}}
                @pharmacy
                @can('orders.refund')
                    @php $prescription = \App\Models\Prescription::where('order_id', $order->id)->with('approver:id,name')->first(); @endphp
                    @if ($prescription)
                        <div class="bg-white shadow rounded-lg p-4 text-sm space-y-1">
                            <h3 class="font-semibold text-gray-800 mb-2">{{ __('Prescription') }}</h3>
                            <p>{{ __('Patient') }}: {{ $prescription->patient_name }}@if ($prescription->patient_phone) · {{ $prescription->patient_phone }}@endif</p>
                            <p>{{ __('Prescriber') }}: {{ $prescription->prescriber_name }}@if ($prescription->prescriber_facility) ({{ $prescription->prescriber_facility }})@endif</p>
                            <p>{{ __('Issued') }}: {{ $prescription->issued_on->format('j M Y') }}@if ($prescription->prescription_number) · {{ __('No.') }} {{ $prescription->prescription_number }}@endif</p>
                            <p>{{ __('Approved by') }}: {{ $prescription->approver?->name }}</p>
                            @if ($prescription->notes)<p class="text-gray-600">{{ $prescription->notes }}</p>@endif
                            @if ($prescription->photo_path)<a href="{{ route('dashboard.inventory.prescriptions.photo', $prescription) }}" target="_blank" class="text-indigo-600 hover:underline">{{ __('See the photo') }}</a>@endif
                        </div>
                    @endif
                @endcan
                @endpharmacy

                {{-- Timeline --}}
                <div class="bg-white shadow rounded-lg p-4">
                    <h3 class="font-semibold text-gray-800 mb-3">{{ __('Timeline') }}</h3>
                    <ul class="text-sm space-y-2">
                        @forelse ($order->events as $event)
                            <li class="flex justify-between">
                                <span class="text-gray-800 capitalize">
                                    {{ str_replace('_', ' ', $event->to_status) }}
                                    <span class="text-gray-400">({{ ucfirst($event->actor_type) }})</span>
                                </span>
                                <span class="text-gray-500">{{ $event->created_at->timezone('Africa/Accra')->format('d M Y, H:i') }}</span>
                            </li>
                        @empty
                            <li class="text-gray-500">{{ __('No events recorded.') }}</li>
                        @endforelse
                    </ul>
                </div>
            </div>

            <div class="space-y-6">
                {{-- Customer --}}
                <div class="bg-white shadow rounded-lg p-4">
                    <h3 class="font-semibold text-gray-800 mb-3">{{ __('Customer') }}</h3>
                    <dl class="text-sm space-y-2">
                        <div>
                            <dt class="text-gray-500">{{ __('Name') }}</dt>
                            <dd class="text-gray-800">{{ $order->customer->name ?? __('(no name)') }}</dd>
                        </div>
                        <div>
                            <dt class="text-gray-500">{{ __('Phone') }}</dt>
                            <dd class="text-gray-800">{{ $order->customer->phone }}</dd>
                        </div>
                        @if ($order->customer->email)
                            <div>
                                <dt class="text-gray-500">{{ __('Email') }}</dt>
                                <dd class="text-gray-800">{{ $order->customer->email }}</dd>
                            </div>
                        @endif
                    </dl>
                    @can('customers.view')
                        <a href="{{ route('dashboard.customers.index', ['search' => $order->customer->phone]) }}" class="inline-block mt-3 text-sm text-indigo-600 hover:underline">
                            {{ __('View customer history →') }}
                        </a>
                    @endcan
                </div>

                {{-- Order info --}}
                <div class="bg-white shadow rounded-lg p-4">
                    <h3 class="font-semibold text-gray-800 mb-3">{{ __('Order info') }}</h3>
                    <dl class="text-sm space-y-2">
                        <div class="flex justify-between">
                            <dt class="text-gray-500">{{ __('Branch') }}</dt>
                            <dd class="text-gray-800">{{ $order->branch->name }}</dd>
                        </div>
                        <div class="flex justify-between">
                            <dt class="text-gray-500">{{ __('Channel') }}</dt>
                            <dd class="text-gray-800 uppercase">{{ $order->channel }}</dd>
                        </div>
                        <div class="flex justify-between">
                            <dt class="text-gray-500">{{ __('Fulfilment') }}</dt>
                            <dd class="text-gray-800 capitalize">{{ str_replace('_', ' ', $order->fulfilment_type) }}</dd>
                        </div>
                        @if ($round ?? null)
                            <div class="flex justify-between">
                                <dt class="text-gray-500">{{ __('Table bill') }}</dt>
                                <dd class="text-gray-800">{{ __('Table :table', ['table' => $order->tableTab?->table?->name]) }} · <a href="{{ route('dashboard.orders.history', ['search' => $round['bill']]) }}" class="text-indigo-600 hover:underline">{{ $round['bill'] }}</a> · {{ __('round :round of :of', $round) }}</dd>
                            </div>
                        @endif
                        <div class="flex justify-between">
                            <dt class="text-gray-500">{{ __('Payment method') }}</dt>
                            <dd class="text-gray-800">{{ ucwords(str_replace('_', ' ', $order->payment_method)) }}</dd>
                        </div>
                        <div class="flex justify-between">
                            <dt class="text-gray-500">{{ __('Payment status') }}</dt>
                            <dd class="text-gray-800 capitalize">{{ $order->payment_status }}</dd>
                        </div>
                        <div class="flex justify-between">
                            <dt class="text-gray-500">{{ __('Placed') }}</dt>
                            <dd class="text-gray-800">{{ $order->placed_at?->timezone('Africa/Accra')->format('d M Y, H:i') }}</dd>
                        </div>
                        @if ($order->cancellation_reason)
                            <div>
                                <dt class="text-gray-500">{{ __('Cancellation reason') }}</dt>
                                <dd class="text-gray-800">{{ $order->cancellation_reason }}</dd>
                            </div>
                        @endif
                    </dl>

                    @if ($order->payment_method === 'momo' && $order->fulfilment_type === 'delivery')
                        @php $feePaidBy = $order->delivery_fee_paid_by ?? 'momo'; @endphp
                        <div class="mt-4 pt-4 border-t border-gray-100 space-y-2">
                            <p class="text-xs font-medium text-gray-500">{{ __('Delivery fee paid') }}</p>
                            @module('delivery')
                            @can('changeDeliveryFeePayer', $order)
                                <form method="POST" action="{{ route('orders.delivery_fee_paid_by', $order) }}" class="flex flex-wrap items-center gap-3 text-sm">
                                    @csrf
                                    <label class="flex items-center gap-1.5">
                                        <input type="radio" name="delivery_fee_paid_by" value="momo" @checked($feePaidBy === 'momo')> {{ __('By MoMo') }}
                                    </label>
                                    <label class="flex items-center gap-1.5">
                                        <input type="radio" name="delivery_fee_paid_by" value="rider_cash" @checked($feePaidBy === 'rider_cash')> {{ __('Cash to rider') }}
                                    </label>
                                    <button type="submit" class="px-3 py-1.5 bg-gray-800 text-white text-xs font-semibold rounded-md hover:bg-gray-900">{{ __('Save') }}</button>
                                </form>
                                <x-input-error :messages="$errors->get('delivery_fee_paid_by')" class="mt-1" />
                            @else
                                <p class="text-sm text-gray-800">{{ $feePaidBy === 'momo' ? __('By MoMo') : __('Cash to rider') }}</p>
                            @endcan
                            @endmodule
                        </div>
                    @endif

                    @can('confirmMomoPayment', $order)
                        @if ($order->payment_method === 'momo' && $order->payment_status === 'pending')
                            <form
                                method="POST" action="{{ route('orders.confirm_momo_payment', $order) }}"
                                class="mt-4 pt-4 border-t border-gray-100 space-y-2"
                            >
                                @csrf
                                <label for="transaction_id" class="block text-xs font-medium text-gray-500">
                                    {{ __('Momo transaction ID') }} <span class="text-red-600">*</span>
                                </label>
                                <input
                                    type="text" name="transaction_id" id="transaction_id" required
                                    class="w-full rounded-md text-sm {{ $errors->has('transaction_id') ? 'border-red-500 ring-1 ring-red-500' : 'border-gray-300' }}"
                                    placeholder="{{ __('e.g. from the Momo confirmation SMS') }}"
                                >
                                <x-input-error :messages="$errors->get('transaction_id')" class="mt-1" />
                                <button type="submit" class="w-full px-4 py-2 bg-gray-800 text-white text-sm font-semibold rounded-md hover:bg-gray-900">
                                    {{ __('Mark paid') }}
                                </button>
                            </form>
                        @endif
                    @endcan
                </div>

                @if ($order->payments->isNotEmpty())
                    <div class="bg-white shadow rounded-lg p-4">
                        <h3 class="font-semibold text-gray-800 mb-3">{{ __('Payments') }}</h3>
                        <ul class="text-sm space-y-2">
                            @foreach ($order->payments as $payment)
                                <li class="flex justify-between gap-2">
                                    <span class="text-gray-800 capitalize">
                                        {{ $payment->provider }}
                                        @if ($payment->provider_reference)
                                            <span class="text-gray-400 font-normal">({{ $payment->provider_reference }})</span>
                                        @endif
                                    </span>
                                    <span class="text-gray-500 capitalize shrink-0">{{ $payment->status }}</span>
                                </li>
                            @endforeach
                        </ul>
                    </div>
                @endif

                @module('refunds')
                @can('requestRefund', $order)
                    <div class="bg-white shadow rounded-lg p-4">
                        <h3 class="font-semibold text-gray-800 mb-3">{{ __('Refunds') }}</h3>

                        @forelse ($order->refunds as $refund)
                            @php
                                $badgeClass = match ($refund->status) {
                                    'completed' => 'bg-green-50 text-green-700',
                                    'denied' => 'bg-red-50 text-red-700',
                                    'approved' => 'bg-amber-50 text-amber-700',
                                    default => 'bg-gray-100 text-gray-600',
                                };
                            @endphp
                            <div class="text-sm py-2 {{ ! $loop->last ? 'border-b border-gray-100' : '' }}">
                                <div class="flex items-center justify-between">
                                    <span class="text-gray-800">GH₵{{ number_format($refund->amount / 100, 2) }}</span>
                                    <span class="text-xs font-medium px-2 py-1 rounded-md capitalize {{ $badgeClass }}">{{ $refund->status }}</span>
                                </div>
                                <p class="text-gray-500 text-xs mt-1">{{ $refund->reason }}</p>
                                <p class="text-gray-400 text-xs mt-1">
                                    {{ __('Requested by :name on :date', ['name' => $refund->requestedBy->name, 'date' => $refund->created_at->timezone('Africa/Accra')->format('d M Y, H:i')]) }}
                                </p>

                                @can('complete', $refund)
                                    <form method="POST" action="{{ route('dashboard.refunds.complete', $refund) }}" class="mt-2">
                                        @csrf
                                        <button type="submit" class="text-xs font-semibold text-gray-800 hover:underline">{{ __('Complete refund →') }}</button>
                                    </form>
                                @endcan
                            </div>
                        @empty
                            <p class="text-sm text-gray-400 mb-3">{{ __('No refunds recorded.') }}</p>
                        @endforelse

                        @can('requestRefund', $order)
                            @if ($remainingRefundBalance > 0)
                                <form method="POST" action="{{ route('orders.refunds.store', $order) }}" class="mt-4 pt-4 border-t border-gray-100 space-y-2">
                                    @csrf
                                    <p class="text-xs text-gray-500">
                                        {{ __('Up to GH₵:amount refundable.', ['amount' => number_format($remainingRefundBalance / 100, 2)]) }}
                                    </p>
                                    <label for="amount" class="block text-xs font-medium text-gray-500">{{ __('Amount (GH₵)') }} <span class="text-red-600">*</span></label>
                                    <input
                                        type="number" step="0.01" min="0.01" max="{{ $remainingRefundBalance / 100 }}"
                                        name="amount" id="amount" required value="{{ old('amount') }}"
                                        class="w-full rounded-md text-sm {{ $errors->has('amount') ? 'border-red-500 ring-1 ring-red-500' : 'border-gray-300' }}"
                                    >
                                    <x-input-error :messages="$errors->get('amount')" class="mt-1" />

                                    <label for="reason" class="block text-xs font-medium text-gray-500">{{ __('Reason') }} <span class="text-red-600">*</span></label>
                                    <textarea
                                        name="reason" id="reason" rows="2" required
                                        class="w-full rounded-md text-sm {{ $errors->has('reason') ? 'border-red-500 ring-1 ring-red-500' : 'border-gray-300' }}"
                                    >{{ old('reason') }}</textarea>
                                    <x-input-error :messages="$errors->get('reason')" class="mt-1" />

                                    <button type="submit" class="w-full px-4 py-2 bg-gray-800 text-white text-sm font-semibold rounded-md hover:bg-gray-900">
                                        {{ $canRefundDirectly ? __('Refund') : __('Request refund') }}
                                    </button>
                                </form>
                            @endif
                        @endcan
                    </div>
                @endcan
                @endmodule
            </div>
            </div>
        </div>
    </div>
    @include('partials.print-script', ['printBranchId' => $order->branch_id])
</x-app-layout>
