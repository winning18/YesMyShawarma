<x-app-layout>
    <x-slot name="header">
        <div class="flex justify-between items-center">
            <h2 class="font-semibold text-xl text-gray-800 leading-tight">{{ __('Users') }}</h2>
            @if ($canCreate)
                <a href="{{ route('dashboard.users.create') }}" class="px-3 py-1.5 bg-gray-800 text-white text-sm font-semibold rounded-md hover:bg-gray-900">
                    {{ __('Add user') }}
                </a>
            @endif
        </div>
    </x-slot>

    <div class="max-w-screen-2xl mx-auto py-8 px-4 lg:px-8 space-y-6">
        @if (session('status'))
            <div class="rounded-md bg-green-50 text-green-700 text-sm px-4 py-2">{{ session('status') }}</div>
        @endif

        {{-- Cards and a search (owner, 2026-11-28). The search filters the cards already on the page. --}}
        <x-list-search :placeholder="__('Search by name, email, Staff ID, role or branch')" :empty="__('No users match. Check the spelling, or search by email or Staff ID.')">
            <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3 2xl:grid-cols-4">
                @foreach ($users as $row)
                    @php
                        $user = $row['user'];
                        $initials = collect(preg_split('/\s+/', trim($user->name)))->filter()->take(2)->map(fn ($w) => mb_strtoupper(mb_substr($w, 0, 1)))->implode('');
                        $search = mb_strtolower(implode(' ', [$user->name, $user->email, $user->staff_code, ...collect($row['roles'])->map(fn ($a) => str($a['role'])->headline().' '.($a['branch']?->name ?? ''))->all()]));
                    @endphp
                    <div data-search="{{ $search }}"
                        class="bg-white shadow rounded-lg p-5 flex flex-col gap-3 {{ $user->suspended_at ? 'opacity-75' : '' }}">
                        <div class="flex items-start gap-3">
                            <div class="shrink-0 w-11 h-11 rounded-full bg-gray-100 text-gray-700 flex items-center justify-center font-semibold" aria-hidden="true">{{ $initials ?: '?' }}</div>
                            <div class="min-w-0">
                                <p class="font-semibold text-gray-800 truncate">{{ $user->name }}</p>
                                <p class="text-sm text-gray-500 truncate">{{ $user->email }}</p>
                                @if ($user->staff_code)
                                    <p class="text-xs text-gray-500 mt-0.5">{{ __('Staff ID') }}: <span class="font-mono">{{ $user->staff_code }}</span></p>
                                @endif
                            </div>
                        </div>

                        @if ($user->suspended_at)
                            <span class="self-start text-xs px-2 py-0.5 rounded-md bg-red-50 text-red-700 font-semibold">{{ __('Suspended') }}</span>
                        @endif

                        <div class="flex flex-wrap gap-2">
                            @forelse ($row['roles'] as $assignment)
                                <span class="text-xs px-2 py-1 rounded-md bg-gray-100 text-gray-700">
                                    {{ str($assignment['role'])->headline() }}{{ $assignment['branch'] ? ' · '.$assignment['branch']->name : '' }}
                                </span>
                            @empty
                                <span class="text-xs text-gray-400">{{ __('No roles assigned') }}</span>
                            @endforelse
                        </div>

                        <div class="mt-auto pt-3 border-t border-gray-100">
                            <a href="{{ route('dashboard.users.edit', $user) }}" class="inline-block px-3 py-1.5 border border-gray-300 rounded-md text-sm font-semibold text-gray-700 hover:bg-gray-50">
                                {{ __('Edit') }}
                            </a>
                        </div>
                    </div>
                @endforeach
            </div>
        </x-list-search>
    </div>
</x-app-layout>
