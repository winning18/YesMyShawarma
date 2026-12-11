{{-- Terms, Refund, Privacy and Cookie policies: text written under Website content (PolicyController). --}}
<x-customer-layout :title="$meta['title']" :og-description="$meta['description']">
    <x-slot name="pageHeader">{{ $heading }}</x-slot>

    <div class="max-w-3xl mx-auto text-brand-black page-content">
        {{ $body }}

        @if ($facebookNotice ?? false)
            <h2>{{ __('Facebook Pixel') }}</h2>
            @php $pharmacy = app(\App\Services\Settings\BusinessType::class)->current() === \App\Services\Settings\BusinessType::PHARMACY; @endphp
            <p>{{ __('If you accept cookies, :name uses the Facebook Pixel and Facebook\'s Conversions API to measure its adverts on Facebook and Instagram.', ['name' => config('app.name')]) }}
                {{ $pharmacy
                    ? __('Facebook (Meta Platforms) then receives the pages you visit and the total of each completed order, never which products you looked at or bought, along with your device\'s IP address and browser details.')
                    : __('Facebook (Meta Platforms) then receives the pages you visit, the items you view and add to your cart, and your completed orders with their total, along with your device\'s IP address and browser details.') }}
                {{ __('When you place an order, your phone number and email are sent only in a scrambled (hashed) form that Facebook uses to match you to your Facebook account. If you decline cookies, nothing is sent to Facebook. You can change your choice at any time with Cookie preferences at the bottom of every page.') }}</p>
        @endif
    </div>
</x-customer-layout>
