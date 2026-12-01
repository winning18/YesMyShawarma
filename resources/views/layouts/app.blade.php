<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" @class(['dark' => $darkMode ?? false])>
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">

        <title>{{ config('app.name', 'Laravel') }}</title>

        @include('partials.brand-head')


        <!-- Scripts -->
        @include('partials.reverb-config')
        @include('partials.form-feedback')
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body class="font-sans antialiased">
        <div class="min-h-screen flex bg-gray-100" x-data="{
            sidebarOpen: false,
            // Desktop: the sidebar collapses and opens (2026-11-20), remembered on this device.
            sidebarCollapsed: (() => { try { return localStorage.getItem('sidebarCollapsed') === '1'; } catch (e) { return false; } })(),
            toggleSidebar() {
                this.sidebarCollapsed = ! this.sidebarCollapsed;
                try { localStorage.setItem('sidebarCollapsed', this.sidebarCollapsed ? '1' : '0'); } catch (e) {}
            },
        }">
            @include('layouts.navigation')

            <div class="flex-1 flex flex-col min-w-0">
                <button type="button" x-show="sidebarCollapsed" x-cloak @click="toggleSidebar()"
                    class="hidden md:flex fixed top-3 left-3 z-30 items-center gap-1 px-2.5 py-2 rounded-md bg-white border border-gray-200 shadow-sm text-gray-600 hover:text-gray-900"
                    title="{{ __('Show menu') }}" aria-label="{{ __('Show menu') }}">
                    <svg class="h-5 w-5" stroke="currentColor" fill="none" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16" /></svg>
                </button>
                <!-- Mobile top bar -->
                <div class="md:hidden flex items-center justify-between h-16 px-4 bg-white border-b border-gray-100 shrink-0">
                    <a href="{{ route('dashboard') }}">
                        <x-application-logo class="block h-12 w-auto max-w-[11rem] object-contain" />
                    </a>
                    <x-topbar-tools class="ms-auto me-1" :dark-mode="$darkMode ?? false" />
                    <button @click="sidebarOpen = true" aria-label="{{ __('Open menu') }}" class="p-2 rounded-md text-gray-400 hover:text-gray-500 hover:bg-gray-100 focus:outline-none">
                        <svg class="h-6 w-6" stroke="currentColor" fill="none" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16" />
                        </svg>
                    </button>
                </div>

                <!-- Desktop top bar (2026-11-30): the alert bell and dark mode, on every page. -->
                <div class="hidden md:flex items-center justify-end h-14 px-4 sm:px-6 lg:px-8 bg-white border-b border-gray-100 shrink-0">
                    <x-topbar-tools :dark-mode="$darkMode ?? false" />
                </div>

                {{-- Products, Stock and Settings: their tabs (SectionTabs). --}}
                <x-section-tabs />
                {{-- Inner pages: back to their list (BackLinks). --}}
                <x-back-link />

                <!-- Page Heading -->
                @isset($header)
                    <header class="bg-white shadow">
                        <div class="max-w-screen-2xl mx-auto py-6 px-4 sm:px-6 lg:px-8">
                            {{ $header }}
                        </div>
                    </header>
                @endisset

                <!-- Page Content -->
                <main class="flex-1 staff-main">
                    {{ $slot }}
                </main>
            </div>
        </div>

        @include('partials.shift-widget-script')
        @include('partials.date-range-picker-script')
    </body>
</html>
