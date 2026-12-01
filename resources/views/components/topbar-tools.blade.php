@props(['rider' => false, 'darkMode' => false])

{{-- The top bar's tools (owner, 2026-11-30): the alert bell (the `alert_bell` module, staff only) and dark mode. --}}
<div {{ $attributes->merge(['class' => 'flex items-center gap-2']) }}>
    @unless ($rider)
        @if (app(\App\Services\Modules\ModuleService::class)->enabled('alert_bell') && view()->exists('components.alert-bell'))
            <x-alert-bell />
        @endif
    @endunless
    <x-appearance-toggle :dark="$darkMode" />
</div>
