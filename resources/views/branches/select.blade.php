<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">
            {{ __('Choose your branch') }}
        </h2>
    </x-slot>

    <div class="py-12">
        <div class="max-w-screen-2xl mx-auto px-4 sm:px-6 lg:px-8">
            <div class="bg-white overflow-hidden shadow-sm sm:rounded-lg">
                <div class="p-6 text-gray-900">
                    <x-auth-session-status class="mb-4" :status="session('status')" />

                    <p class="mb-4 text-sm text-gray-600">
                        {{ __('Your account holds roles at more than one branch. Pick which one you\'re working from.') }}
                    </p>

                    <form method="POST" action="{{ route('branches.select.store') }}" class="space-y-4">
                        @csrf

                        {{-- Tiles (owner, 2026-11-28): the branch's photo and name; tap one, then Continue. --}}
                        <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-4 2xl:grid-cols-5 gap-3">
                            @foreach ($branches as $branch)
                                <label class="relative bg-white border border-gray-200 rounded-lg p-3 flex flex-col gap-2 cursor-pointer hover:border-gray-400 has-[:checked]:border-gray-800 has-[:checked]:ring-2 has-[:checked]:ring-gray-800">
                                    <input type="radio" name="branch_id" value="{{ $branch->id }}" @checked($branch->id === $currentBranchId) required class="absolute top-3 right-3">
                                    <x-branch-image :branch="$branch" class="w-full aspect-[4/3] rounded-md" />
                                    <span class="text-sm font-semibold text-gray-800">{{ $branch->name }}</span>
                                    @if ($branch->id === $currentBranchId)
                                        <span class="text-xs font-medium text-green-700">{{ __('Currently serving') }}</span>
                                    @endif
                                </label>
                            @endforeach
                        </div>

                        <x-primary-button>{{ __('Continue') }}</x-primary-button>
                    </form>

                    @if ($isStaff ?? false)
                        {{--
                            Picking a branch is mandatory for a multi-branch
                            staff member (no shift is started here anymore —
                            that only happens on the Dashboard, once a
                            branch is current), so this is their only way
                            off this page besides actually picking one.
                        --}}
                        <form method="POST" action="{{ route('logout') }}" class="mt-3">
                            @csrf
                            <button type="submit" class="text-sm text-gray-600 hover:text-gray-900 underline">
                                {{ __('Not ready? Log out instead.') }}
                            </button>
                        </form>
                    @endif
                </div>
            </div>
        </div>
    </div>
</x-app-layout>
