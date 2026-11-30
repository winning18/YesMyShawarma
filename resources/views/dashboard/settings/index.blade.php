<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">{{ __('Settings') }}</h2>
    </x-slot>

    <div class="max-w-screen-2xl mx-auto py-8 px-4 lg:px-8 space-y-4">
        @if (session('status'))
            <div class="rounded-md bg-green-50 text-green-700 text-sm px-4 py-2">{{ session('status') }}</div>
        @endif

        <form method="POST" action="{{ route('dashboard.settings.update') }}" class="bg-white shadow rounded-lg p-6 space-y-6">
            @csrf
            @method('PUT')

            <div>
                <h3 class="font-semibold text-gray-800">{{ __('Order reference numbers') }}</h3>
                <p class="text-sm text-gray-500">
                    {{ __('The prefix shown on every order reference, e.g. :example. A random 6-character code is added automatically.', ['example' => $posPrefix.'-4F8K2Q']) }}
                </p>
            </div>

            <div>
                <x-input-label for="order_reference_prefix_pos" :value="__('POS orders prefix')" required />
                <x-text-input
                    id="order_reference_prefix_pos" name="order_reference_prefix_pos" type="text"
                    class="mt-1 block w-full uppercase" :value="old('order_reference_prefix_pos', $posPrefix)" required
                    pattern="[A-Za-z0-9-]+" maxlength="20"
                />
                <x-input-error class="mt-2" :messages="$errors->get('order_reference_prefix_pos')" />
            </div>

            @module('website')
            <div>
                <x-input-label for="order_reference_prefix_web" :value="__('Web orders prefix')" required />
                <x-text-input
                    id="order_reference_prefix_web" name="order_reference_prefix_web" type="text"
                    class="mt-1 block w-full uppercase" :value="old('order_reference_prefix_web', $webPrefix)" required
                    pattern="[A-Za-z0-9-]+" maxlength="20"
                />
                <x-input-error class="mt-2" :messages="$errors->get('order_reference_prefix_web')" />
            </div>
            @endmodule

            @module('bolt_food')
            <div>
                <x-input-label for="order_reference_prefix_bolt_food" :value="__('Bolt Food orders prefix')" required />
                <x-text-input
                    id="order_reference_prefix_bolt_food" name="order_reference_prefix_bolt_food" type="text"
                    class="mt-1 block w-full uppercase" :value="old('order_reference_prefix_bolt_food', $boltFoodPrefix)" required
                    pattern="[A-Za-z0-9-]+" maxlength="20"
                />
                <p class="text-xs text-gray-400 mt-1">{{ __('For orders taken at the POS with payment method set to Bolt Food, so they\'re distinguishable from real in-house sales at a glance.') }}</p>
                <x-input-error class="mt-2" :messages="$errors->get('order_reference_prefix_bolt_food')" />
            </div>
            @endmodule

            @module('whatsapp_reward')
            <div>
                <x-input-label for="order_reference_prefix_whatsapp" :value="__('WhatsApp group orders prefix')" required />
                <x-text-input
                    id="order_reference_prefix_whatsapp" name="order_reference_prefix_whatsapp" type="text"
                    class="mt-1 block w-full uppercase" :value="old('order_reference_prefix_whatsapp', $whatsappPrefix)" required
                    pattern="[A-Za-z0-9-]+" maxlength="20"
                />
                <x-input-error class="mt-2" :messages="$errors->get('order_reference_prefix_whatsapp')" />
            </div>
            @endmodule

            @module('freebies')
            <div>
                <x-input-label for="order_reference_prefix_freebie" :value="__('Freebies prefix')" required />
                <x-text-input
                    id="order_reference_prefix_freebie" name="order_reference_prefix_freebie" type="text"
                    class="mt-1 block w-full uppercase" :value="old('order_reference_prefix_freebie', $freebiePrefix)" required
                    pattern="[A-Za-z0-9-]+" maxlength="20"
                />
                <x-input-error class="mt-2" :messages="$errors->get('order_reference_prefix_freebie')" />
            </div>
            @endmodule

            <p class="text-xs text-gray-400">
                {{ __('Letters, numbers and dashes only. Only applies to new orders. Existing references are never changed.') }}
            </p>

            @module('whatsapp_reward')
            <div class="border-t border-gray-100 pt-6">
                <h3 class="font-semibold text-gray-800">{{ __('WhatsApp group reward') }}</h3>
                <p class="text-sm text-gray-500 mb-3">{{ __('Taken off the food (never drinks) of every WhatsApp group order at the POS, pickup only. On a promotion day, an order that earns the promotion gets that instead.') }}</p>
                <x-input-label for="whatsapp_reward" :value="__('Amount (GH₵)')" required />
                <x-text-input id="whatsapp_reward" name="whatsapp_reward" type="number" min="0" step="0.01" class="mt-1 block w-40" :value="old('whatsapp_reward', $whatsappReward)" required />
                <x-input-error class="mt-2" :messages="$errors->get('whatsapp_reward')" />
            </div>
            @endmodule

            @can('business.manage')
            <div class="border-t border-gray-100 pt-6">
                <h3 class="font-semibold text-gray-800">{{ __('MoMo payments') }}</h3>
                <input type="hidden" name="momo_check_transaction_id" value="0">
                <label class="flex items-start gap-3 mt-2">
                    <input type="checkbox" data-switch name="momo_check_transaction_id" value="1" @checked(old('momo_check_transaction_id', $checksMomo)) class="mt-1 rounded border-gray-300">
                    <span>
                        <span class="block text-sm font-medium text-gray-800">{{ __('Check MoMo payments with the transaction ID') }}</span>
                        <span class="block text-xs text-gray-500">{{ __('On: a MoMo sale stays "payment pending" until staff enter the transaction ID from the customer\'s confirmation SMS, and each ID can be used only once. Off: MoMo is marked paid at once; staff can still note the ID.') }}</span>
                    </span>
                </label>
            </div>

            {{-- Owner, 2026-11-28: the cash question at the till, and (a restaurant's) till orders off the Orders tab. --}}
            <div class="border-t border-gray-100 pt-6">
                <h3 class="font-semibold text-gray-800">{{ __('Cash payments') }}</h3>
                <input type="hidden" name="confirm_cash_received" value="0">
                <label class="flex items-start gap-3 mt-2">
                    <input type="checkbox" data-switch name="confirm_cash_received" value="1" @checked(old('confirm_cash_received', $confirmsCash)) class="mt-1 rounded border-gray-300">
                    <span>
                        <span class="block text-sm font-medium text-gray-800">{{ __('Ask the cashier to confirm the cash is received') }}</span>
                        <span class="block text-xs text-gray-500">{{ __('On: before a cash sale or bill is saved, the till asks the cashier to confirm the cash is in hand. Off: no question.') }}</span>
                    </span>
                </label>
            </div>

            @restaurant
            <div class="border-t border-gray-100 pt-6">
                <h3 class="font-semibold text-gray-800">{{ __('Orders tab') }}</h3>
                <input type="hidden" name="till_orders_off_board" value="0">
                <label class="flex items-start gap-3 mt-2">
                    <input type="checkbox" data-switch name="till_orders_off_board" value="1" @checked(old('till_orders_off_board', $tillOrdersOffBoard)) class="mt-1 rounded border-gray-300">
                    <span>
                        <span class="block text-sm font-medium text-gray-800">{{ __('Keep till orders off the Orders tab') }}</span>
                        <span class="block text-xs text-gray-500">{{ __('On: orders taken at the till (pickup, dine in) don\'t show on the Orders tab, which then shows website and delivery orders only. The kitchen screens still get every order, and a till order is marked done when the kitchen marks it ready (or as it\'s paid, at a branch without a kitchen screen). Off: every order shows on the Orders tab.') }}</span>
                    </span>
                </label>
            </div>
            @endrestaurant
            @endcan

            @module('tables')
            @can('business.manage')
            <div class="border-t border-gray-100 pt-6">
                <h3 class="font-semibold text-gray-800">{{ __('How the POS works') }}</h3>
                <p class="text-sm text-gray-500 mb-3">{{ __('Eat-in tables, quick counter sales, or both.') }}</p>
                @php $mode = old('pos_mode', $posMode); @endphp
                @foreach ([
                    'both' => [__('Tables and quick sale'), __('The POS opens on the tables, with Quick sale for takeaway a tap away.')],
                    'tables' => [__('Tables only'), __('Every order belongs to a table. (Bolt Food orders and freebies need Quick sale.)')],
                    'quick' => [__('Quick sale only'), __('The menu and a single order, no tables.')],
                ] as $value => [$label, $hint])
                    <label class="flex items-start gap-3 mb-2">
                        <input type="radio" name="pos_mode" value="{{ $value }}" @checked($mode === $value) class="mt-1">
                        <span>
                            <span class="block text-sm font-medium text-gray-800">{{ $label }}</span>
                            <span class="block text-xs text-gray-500">{{ $hint }}</span>
                        </span>
                    </label>
                @endforeach
                <x-input-error class="mt-2" :messages="$errors->get('pos_mode')" />
            </div>
            @endcan
            @endmodule

            {{-- Prices per branch (owner, 2026-11-30, GAP 16): owners and general managers. --}}
            @if ($canSetBranchPrices && $priceBranches->count() > 1)
            <div class="border-t border-gray-100 pt-6" x-data="{ on: @js((bool) old('prices_by_branch', $pricesByBranch)), was: @js($pricesByBranch) }">
                <h3 class="font-semibold text-gray-800">{{ __('Prices') }}</h3>
                <label class="flex items-start gap-2 text-sm mt-2">
                    <input type="hidden" name="prices_by_branch" value="0">
                    <input type="checkbox" data-switch name="prices_by_branch" value="1" x-model="on" class="mt-0.5 rounded border-gray-300">
                    <span>{{ __('Branches have different prices') }}<span class="block text-xs text-gray-500">{{ __('Set each branch\'s shop and online price on the product\'s page, under Prices at each branch. A branch with no price of its own uses the usual one.') }}</span></span>
                </label>
                <div x-show="was && !on" x-cloak class="mt-3 rounded-md bg-amber-50 px-3 py-2">
                    <label for="prices_from_branch_id" class="block text-sm font-medium text-amber-800">{{ __('Which branch\'s prices should every branch use?') }}</label>
                    <select id="prices_from_branch_id" name="prices_from_branch_id" :required="was && !on" class="mt-1 rounded-md border-gray-300 text-sm">
                        <option value="">{{ __('Choose a branch') }}</option>
                        @foreach ($priceBranches as $b)<option value="{{ $b->id }}">{{ $b->name }}</option>@endforeach
                    </select>
                    <p class="text-xs text-amber-800 mt-1">{{ __('Its prices become the usual prices, and the other branches\' own prices are removed. Open sales show the new prices before payment.') }}</p>
                    <x-input-error class="mt-2" :messages="$errors->get('from_branch_id')" />
                </div>
            </div>
            @endif

            {{-- A pharmacy's or shop's return window (R3, owner 2026-11-27). --}}
            @unlessrestaurant
            @can('business.manage')
            <div class="border-t border-gray-100 pt-6">
                <h3 class="font-semibold text-gray-800">{{ __('Returns at the till') }}</h3>
                <label for="returns_days" class="block text-sm text-gray-500 mb-2">{{ __('How many days after a sale items can be brought back. 0 means no returns at the till (a manager can still refund from Refunds).') }}</label>
                <div class="flex items-center gap-2">
                    <input id="returns_days" name="returns_days" type="number" min="0" max="365" value="{{ old('returns_days', $returnsDays) }}" class="w-24 rounded-md text-sm {{ $errors->has('returns_days') ? 'border-red-600 ring-1 ring-red-600' : 'border-gray-300' }}">
                    <span class="text-sm text-gray-600">{{ __('days') }}</span>
                </div>
                <x-input-error class="mt-2" :messages="$errors->get('returns_days')" />
            </div>
            @module('weighed_items')
            <div class="border-t border-gray-100 pt-6">
                <h3 class="font-semibold text-gray-800">{{ __('Scale labels') }}</h3>
                <p class="text-sm text-gray-500 mb-2">{{ __('What your label scale prints in its barcodes. Check one label: most carry the weight.') }}</p>
                @foreach (['weight' => __('The weight (the till works out the price)'), 'price' => __('The price (worked out by the scale)')] as $mode => $label)
                    <label class="flex items-center gap-2 text-sm mb-1"><input type="radio" name="scale_label_mode" value="{{ $mode }}" @checked(old('scale_label_mode', $scaleLabelMode) === $mode)> {{ $label }}</label>
                @endforeach
            </div>
            @endmodule
            <div class="border-t border-gray-100 pt-6">
                <h3 class="font-semibold text-gray-800">{{ __('Expiry warning') }}</h3>
                <label for="expiry_warning_days" class="block text-sm text-gray-500 mb-2">{{ __('Batches expiring within this many days show under Stock, Expiry, on the Dashboard and in the Monday alert.') }}</label>
                <div class="flex items-center gap-2">
                    <input id="expiry_warning_days" name="expiry_warning_days" type="number" min="1" max="730" value="{{ old('expiry_warning_days', $expiryWarningDays) }}" class="w-24 rounded-md text-sm {{ $errors->has('expiry_warning_days') ? 'border-red-600 ring-1 ring-red-600' : 'border-gray-300' }}">
                    <span class="text-sm text-gray-600">{{ __('days') }}</span>
                </div>
                <x-input-error class="mt-2" :messages="$errors->get('expiry_warning_days')" />
            </div>
            <div class="border-t border-gray-100 pt-6">
                <h3 class="font-semibold text-gray-800">{{ __('Pack price warning') }}</h3>
                <label for="pack_discount_warning_percent" class="block text-sm text-gray-500 mb-2">{{ __('Warn when a pack is more than this much cheaper than buying its units one at a time. It only warns; the price still saves.') }}</label>
                <div class="flex items-center gap-2">
                    <input id="pack_discount_warning_percent" name="pack_discount_warning_percent" type="number" min="1" max="99" value="{{ old('pack_discount_warning_percent', $packDiscountWarningPercent) }}" class="w-24 rounded-md text-sm {{ $errors->has('pack_discount_warning_percent') ? 'border-red-600 ring-1 ring-red-600' : 'border-gray-300' }}">
                    <span class="text-sm text-gray-600">%</span>
                </div>
                <x-input-error class="mt-2" :messages="$errors->get('pack_discount_warning_percent')" />
            </div>
            @endcan
            @endrestaurant

            @module('delivery')
            <div class="border-t border-gray-100 pt-6">
                <h3 class="font-semibold text-gray-800">{{ __('Delivery fees') }}</h3>
                <p class="text-sm text-gray-500 mb-3">{{ __('The fee is the straight-line distance from the branch times the rate per km, rounded to whole cedis and never below the minimum fee.') }}</p>
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                    @foreach (['delivery_rate_per_km' => __('Per km (GH₵)'), 'delivery_minimum_fee' => __('Minimum fee (GH₵)'), 'delivery_minimum_order' => __('Smallest order for delivery (GH₵)')] as $field => $label)
                        <div>
                            <x-input-label :for="$field" :value="$label" required />
                            <x-text-input :id="$field" :name="$field" type="number" min="0" step="0.01" class="mt-1 block w-full" :value="old($field, $deliveryFees[$field])" required />
                            <x-input-error class="mt-2" :messages="$errors->get($field)" />
                        </div>
                    @endforeach
                </div>

                @can('business.manage')
                    <fieldset class="mt-5">
                        <legend class="text-sm font-semibold text-gray-800">{{ __('Who gets the delivery fee?') }}</legend>
                        <p class="text-xs text-gray-500 mb-2">{{ __('Customers always pay it. Riders always hand in the food money they collect, at a rider cash-up.') }}</p>
                        @php $handling = old('delivery_fee_handling', $deliveryFeeHandling); @endphp
                        <label class="flex items-start gap-3 mb-2">
                            <input type="radio" name="delivery_fee_handling" value="handed_in" @checked($handling === 'handed_in') class="mt-1">
                            <span>
                                <span class="block text-sm font-medium text-gray-800">{{ __('The business: riders hand fees in') }}</span>
                                <span class="block text-xs text-gray-500">{{ __('Fees are handed in with the food money and count as the business\'s income ("Delivery fees received" in Sales and Profit).') }}</span>
                            </span>
                        </label>
                        <label class="flex items-start gap-3">
                            <input type="radio" name="delivery_fee_handling" value="kept_by_rider" @checked($handling === 'kept_by_rider') class="mt-1">
                            <span>
                                <span class="block text-sm font-medium text-gray-800">{{ __('The rider: they keep the fees') }}</span>
                                <span class="block text-xs text-gray-500">{{ __('For riders you don\'t employ. Fees stay out of every financial figure. A fee the customer paid to the business by Paystack or MoMo is the rider\'s, and comes off their cash-up.') }}</span>
                            </span>
                        </label>
                        <x-input-error class="mt-2" :messages="$errors->get('delivery_fee_handling')" />
                    </fieldset>
                @endcan
            </div>
            @endmodule

            <x-primary-button>{{ __('Save settings') }}</x-primary-button>
        </form>
    </div>
</x-app-layout>
