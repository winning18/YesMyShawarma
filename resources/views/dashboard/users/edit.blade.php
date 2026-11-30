<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">{{ $targetUser->name }}</h2>
    </x-slot>

    <div class="max-w-screen-2xl mx-auto py-8 px-4 lg:px-8 space-y-6">
        @if (session('status'))
            <div class="rounded-md bg-green-50 text-green-700 text-sm px-4 py-2">{{ session('status') }}</div>
        @endif
        @error('role')
            <div class="rounded-md bg-red-50 text-red-700 text-sm px-4 py-2">{{ $message }}</div>
        @enderror
        @error('user')
            <div class="rounded-md bg-red-50 text-red-700 text-sm px-4 py-2">{{ $message }}</div>
        @enderror
        @error('to_branch_id')
            <div class="rounded-md bg-red-50 text-red-700 text-sm px-4 py-2">{{ $message }}</div>
        @enderror

        @if (session('temporary_password'))
            <div class="rounded-md bg-amber-50 border border-amber-200 text-amber-900 text-sm px-4 py-3 space-y-1">
                <p class="font-semibold">{{ __('One-time password') }}</p>
                <p class="font-mono text-base tracking-wide">{{ session('temporary_password') }}</p>
                <p>{{ __('Shown once. Pass it to :name yourself. They\'ll be forced to set their own on first login.', ['name' => $targetUser->name]) }}</p>
            </div>
        @endif

        <div class="bg-white shadow rounded-lg p-6">
            <p class="text-sm text-gray-500">{{ $targetUser->email }}</p>
            <p class="text-sm text-gray-500">{{ $targetUser->phone ?? __('No phone on file') }}</p>
        </div>

        @if ($targetUser->suspended_at)
            <div class="rounded-lg bg-red-50 border border-red-200 p-4 text-sm text-red-800 space-y-1">
                <p class="font-semibold">{{ __('Suspended') }}</p>
                <p>{{ __('Since :date by :who: ":reason"', ['date' => $targetUser->suspended_at->timezone('Africa/Accra')->format('d M Y, g:ia'), 'who' => $suspendedBy ?? __('unknown'), 'reason' => $targetUser->suspension_reason]) }}</p>
                @if ($canSuspend)
                    <form method="POST" action="{{ route('dashboard.users.unsuspend', $targetUser) }}" class="pt-2">
                        @csrf
                        <button type="submit" class="px-3 py-1.5 bg-gray-800 text-white text-xs font-semibold rounded-md">{{ __('Lift suspension') }}</button>
                    </form>
                @endif
            </div>
        @elseif ($canSuspend)
            <details class="bg-white shadow rounded-lg p-6">
                <summary class="font-semibold text-red-700 cursor-pointer">{{ __('Suspend account') }}</summary>
                <form method="POST" action="{{ route('dashboard.users.suspend', $targetUser) }}" class="mt-3 space-y-2"
                    onsubmit="return confirm(@js(__('Suspend :name? They will be signed out and unable to log in.', ['name' => $targetUser->name])))">
                    @csrf
                    <p class="text-sm text-gray-500">{{ __('They are signed out straight away and cannot log in until the suspension is lifted.') }}</p>
                    <input type="text" name="reason" required maxlength="255" placeholder="{{ __('Reason (required)') }}" class="w-full rounded-md border-gray-300 text-sm">
                    <x-input-error :messages="$errors->get('reason')" />
                    <button type="submit" class="px-3 py-1.5 bg-red-700 text-white text-xs font-semibold rounded-md">{{ __('Suspend') }}</button>
                </form>
            </details>
        @endif

        @if (app(\App\Services\Users\PinService::class)->canHavePin($targetUser))
            {{-- Counter sign-in (Express POS step 7b). --}}
            <div class="bg-white shadow rounded-lg p-6 space-y-3">
                <h3 class="font-semibold text-gray-800">{{ app(\App\Services\Users\PinService::class)->approvesAtTheTill($targetUser) ? __('Approval PIN') : __('Counter sign-in') }}</h3>
                <p class="text-sm text-gray-600">
                    {{ __('Staff ID:') }} <strong class="font-mono">{{ $targetUser->staff_code ?? __('given when a PIN is set') }}</strong>
                    · {{ $targetUser->pin ? __('PIN set') : __('No PIN yet') }}
                </p>
                @if (app(\App\Services\Users\PinService::class)->approvesAtTheTill($targetUser))
                    <p class="text-xs text-gray-500">{{ __(':name types their Staff ID and this PIN at a till to approve a price change or a return. It doesn\'t sign them in.', ['name' => $targetUser->name]) }}</p>
                @else
                <p class="text-xs text-gray-500">{{ __('At a counter, :name signs in with their Staff ID and this PIN. Anywhere else they use their email and password.', ['name' => $targetUser->name]) }}</p>
                @endif
                <form method="POST" action="{{ route('dashboard.users.pin.set', $targetUser) }}" class="flex flex-wrap items-end gap-3">
                    @csrf
                    @method('PUT')
                    <div>
                        <label for="pin" class="block text-xs font-medium text-gray-500">{{ $targetUser->pin ? __('New PIN') : __('PIN') }}</label>
                        <input id="pin" name="pin" type="password" inputmode="numeric" pattern="[0-9]*" minlength="4" maxlength="6" required autocomplete="new-password" class="mt-1 w-32 rounded-md border-gray-300 text-sm tracking-widest">
                    </div>
                    <div>
                        <label for="pin_confirmation" class="block text-xs font-medium text-gray-500">{{ __('Type it again') }}</label>
                        <input id="pin_confirmation" name="pin_confirmation" type="password" inputmode="numeric" pattern="[0-9]*" minlength="4" maxlength="6" required autocomplete="new-password" class="mt-1 w-32 rounded-md border-gray-300 text-sm tracking-widest">
                    </div>
                    <x-primary-button>{{ $targetUser->pin ? __('Reset PIN') : __('Set PIN') }}</x-primary-button>
                </form>
                <x-input-error :messages="$errors->get('pin')" />
                @if ($targetUser->pin)
                    <form method="POST" action="{{ route('dashboard.users.pin.clear', $targetUser) }}" onsubmit="return confirm(@js(__('Remove this PIN? They can still sign in with email and password.')))">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="text-sm text-red-600 underline">{{ __('Remove PIN') }}</button>
                    </form>
                @endif
            </div>
        @endif

        <div class="bg-white shadow rounded-lg p-6">
            <h3 class="font-semibold text-gray-800 mb-4">{{ __('Roles') }}</h3>

            <div class="space-y-3 mb-6">
                @forelse ($roles as $assignment)
                    <div class="text-sm">
                        <div class="flex items-center justify-between">
                            <span>{{ str($assignment['role'])->headline() }}{{ $assignment['branch'] ? ' · '.$assignment['branch']->name : '' }}</span>

                            @if ($canManage)
                                <form method="POST" action="{{ route('dashboard.users.roles.remove', $targetUser) }}">
                                    @csrf
                                    @method('DELETE')
                                    <input type="hidden" name="role" value="{{ $assignment['role'] }}">
                                    <input type="hidden" name="branch_id" value="{{ $assignment['branch']?->id }}">
                                    <button type="submit" class="text-red-600 hover:underline">{{ __('Remove') }}</button>
                                </form>
                            @endif
                        </div>

                        @if ($assignment['branch'] && $assignment['role'] !== 'owner')
                        @can('changeBranch', [$targetUser, $assignment['role'], $assignment['branch']->id])
                            <form
                                method="POST" action="{{ route('dashboard.users.change_branch', $targetUser) }}"
                                class="flex items-end gap-2 mt-1.5"
                            >
                                @csrf
                                <input type="hidden" name="role" value="{{ $assignment['role'] }}">
                                <input type="hidden" name="from_branch_id" value="{{ $assignment['branch']->id }}">

                                <div class="flex-1">
                                    <select
                                        name="to_branch_id" required
                                        class="block w-full rounded-md text-xs {{ $errors->has('to_branch_id') ? 'border-red-500 ring-1 ring-red-500' : 'border-gray-300' }}"
                                    >
                                        <option value="">{{ __('Move to branch… *') }}</option>
                                        @foreach ($branches as $branch)
                                            @if ($branch->id !== $assignment['branch']->id)
                                                <option value="{{ $branch->id }}">{{ $branch->name }}</option>
                                            @endif
                                        @endforeach
                                    </select>
                                </div>

                                <button type="submit" class="shrink-0 px-3 py-1.5 text-xs font-semibold text-gray-700 border border-gray-300 rounded-md hover:bg-gray-50">
                                    {{ __('Move') }}
                                </button>
                            </form>
                        @endcan
                        @endif
                    </div>
                @empty
                    <p class="text-sm text-gray-400">{{ __('No roles assigned.') }}</p>
                @endforelse
            </div>

            @if ($canManage)
                <form method="POST" action="{{ route('dashboard.users.roles.add', $targetUser) }}" class="flex items-end gap-3">
                    @csrf

                    <div class="flex-1">
                        <x-input-label for="role" :value="__('Add role')" required />
                        <select id="role" name="role" class="mt-1 block w-full rounded-md border-gray-300" required>
                            @foreach ($availableRoles as $role)
                                <option value="{{ $role }}">{{ str($role)->headline() }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div class="flex-1">
                        <x-input-label for="branch_id" :value="__('At branch')" required />
                        <select id="branch_id" name="branch_id" class="mt-1 block w-full rounded-md border-gray-300" required>
                            @foreach ($branches as $branch)
                                <option value="{{ $branch->id }}">{{ $branch->name }}</option>
                            @endforeach
                        </select>
                    </div>

                    <x-primary-button>{{ __('Add') }}</x-primary-button>
                </form>
            @endif
        </div>

        {{-- Pages (owner, 2026-11-28; PageAccessService): which sidebar pages this person has, at every branch. --}}
        @if ($pageTicks !== null)
            <div class="bg-white shadow rounded-lg p-6">
                <h3 class="font-semibold text-gray-800 mb-1">{{ __('Pages') }}</h3>
                <p class="text-sm text-gray-500 mb-4">{{ __("The pages in :name's menu, at every branch they work at. Their role gives them the ones marked \"from their role\"; change any here. Dashboard and Help are always there; Settings, Users and Branches stay with the owner and managers.", ['name' => $targetUser->name]) }}</p>

                <form method="POST" action="{{ route('dashboard.users.pages.update', $targetUser) }}" class="space-y-4">
                    @csrf
                    @method('PUT')
                    <div class="grid gap-2 sm:grid-cols-2 xl:grid-cols-3">
                        @foreach ($pageTicks as $tick)
                            <label class="flex items-start gap-3 rounded-md border border-gray-200 p-3 {{ ! $tick['on'] && ! $tick['can_add'] ? 'opacity-60' : '' }}">
                                <input type="hidden" name="pages[{{ $tick['key'] }}]" value="0">
                                <input type="checkbox" data-switch name="pages[{{ $tick['key'] }}]" value="1" @checked($tick['on']) @disabled(! $tick['on'] && ! $tick['can_add']) class="mt-0.5 rounded border-gray-300">
                                <span>
                                    <span class="block text-sm font-medium text-gray-800">{{ $tick['label'] }}</span>
                                    <span class="block text-xs text-gray-500">
                                        @if ($tick['changed'])
                                            {{ $tick['on'] ? __('Added for this person') : __('Taken away from this person') }}
                                        @elseif ($tick['on'])
                                            {{ __('From their role') }}
                                        @elseif (! $tick['can_add'])
                                            {{ __("You don't have this page, so you can't give it") }}
                                        @else
                                            {{ __('Not in their role') }}
                                        @endif
                                    </span>
                                </span>
                            </label>
                        @endforeach
                    </div>
                    <x-primary-button>{{ __('Save pages') }}</x-primary-button>
                </form>
            </div>
        @endif

        @if ($canManage && $targetUser->id !== auth()->id())
            <div class="bg-white shadow rounded-lg p-6 border border-red-100">
                <h3 class="font-semibold text-red-700 mb-1">{{ __('Delete account') }}</h3>
                <p class="text-sm text-gray-500 mb-4">
                    {{ __('Removes their access and every role immediately, and clears their name, email and phone. The email and phone become free to use on a new account right away. Past orders and shifts they were attributed to are unaffected.') }}
                </p>

                <form
                    method="POST" action="{{ route('dashboard.users.destroy', $targetUser) }}"
                    onsubmit="return confirm({{ Js::from(__('Delete :name\'s account? This cannot be undone from here.', ['name' => $targetUser->name])) }})"
                >
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="px-4 py-2 bg-red-600 text-white text-sm font-semibold rounded-md hover:bg-red-700">
                        {{ __('Delete account') }}
                    </button>
                </form>
            </div>
        @endif
    </div>
</x-app-layout>
