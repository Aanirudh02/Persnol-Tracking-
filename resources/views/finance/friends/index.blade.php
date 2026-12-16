<x-app-layout title="Friends & Splits">
    @php
        $personPill = ['owes_me' => 'bg-emerald-100 text-emerald-800', 'i_owe' => 'bg-rose-100 text-rose-800', 'equal' => 'bg-amber-100 text-amber-800', 'settled' => 'bg-slate-100 text-slate-600'];
        $totalTone = fn (float $net): string => $net > 0 ? 'text-emerald-700' : ($net < 0 ? 'text-rose-700' : 'text-slate-500');
    @endphp
    <div class="space-y-5">
        <div class="flex flex-wrap items-end justify-between gap-3">
            <div>
                <h1 class="text-2xl font-bold text-slate-900">Friends & Splits</h1>
                <p class="text-sm text-slate-500">Click a name to see every transaction with that person.</p>
            </div>
            <div class="flex w-full gap-2 sm:w-auto">
                <button type="button" onclick="document.getElementById('add-friend-modal').classList.remove('hidden')" class="flex-1 rounded-xl border border-slate-300 bg-white px-4 py-2.5 text-sm font-semibold text-slate-700 hover:bg-slate-50 sm:flex-none">+ Add person</button>
                @if($hasFriends)
                    <button type="button" onclick="document.getElementById('add-split-modal').classList.remove('hidden')" class="flex-1 rounded-xl bg-slate-900 px-4 py-2.5 text-sm font-semibold text-white hover:bg-slate-700 sm:flex-none">+ Add split</button>
                @endif
            </div>
        </div>

        @include('finance.ledger._tabs', ['active' => 'people'])

        <div class="grid grid-cols-2 gap-3">
            <div class="rounded-2xl border border-slate-200 bg-white px-4 py-3 shadow-sm">
                <p class="text-xs font-semibold text-slate-500">Owed to me</p>
                <p class="text-lg font-bold text-emerald-700">₹{{ number_format($totalOwedToMe, 2) }}</p>
                @if($oneTimeOwedToMe > 0)
                    <p class="text-xs text-slate-500">₹{{ number_format($oneTimeOwedToMe, 2) }} of it from <a href="{{ route('friends.index', ['status' => 'one_time']) }}" class="font-semibold underline">one-time people</a></p>
                @endif
            </div>
            <div class="rounded-2xl border border-slate-200 bg-white px-4 py-3 shadow-sm">
                <p class="text-xs font-semibold text-slate-500">I owe</p>
                <p class="text-lg font-bold text-rose-700">₹{{ number_format($totalIOwe, 2) }}</p>
                @if($oneTimeIOwe > 0)
                    <p class="text-xs text-slate-500">₹{{ number_format($oneTimeIOwe, 2) }} of it to <a href="{{ route('friends.index', ['status' => 'one_time']) }}" class="font-semibold underline">one-time people</a></p>
                @endif
            </div>
        </div>

        @include('finance.ledger._filters', ['placeholder' => 'Search a name'])

        <div class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
            @if($people->isNotEmpty())
                <div class="hidden border-b border-slate-200 bg-slate-50 px-5 py-3 text-xs font-bold text-slate-500 md:grid md:grid-cols-[minmax(0,1fr)_150px_80px_130px_110px] md:gap-4" aria-hidden="true">
                    <span>Name</span><span>Status</span><span class="text-right">Entries</span><span class="text-right">Total</span><span></span>
                </div>
            @endif
            <ul class="divide-y divide-slate-100">
                @forelse($people as $person)
                    @php
                        $friend = $person['friend'];
                        $deleteAsk = [
                            'title' => 'Delete '.$friend->name.'?',
                            'message' => 'This person has no records, so nothing else changes.',
                            'field' => 'confirmed',
                            'choices' => [['value' => '1', 'label' => 'Delete '.$friend->name, 'detail' => $friend->phone ?: 'No phone saved', 'tone' => 'danger']],
                        ];
                    @endphp
                    <li class="grid grid-cols-[minmax(0,1fr)_auto_auto] items-center gap-x-3 px-4 py-3 md:grid-cols-[minmax(0,1fr)_150px_80px_130px_110px] md:gap-4 md:px-5">
                        <a href="{{ route('friends.show', $friend) }}" class="min-w-0 py-1">
                            <span class="block font-bold text-slate-900 underline-offset-2 hover:underline [overflow-wrap:anywhere]">{{ $friend->name }}</span>
                            @if($friend->notes)
                                <span class="block truncate text-xs text-slate-500" title="{{ $friend->notes }}">{{ $friend->notes }}</span>
                            @endif
                            <span class="mt-1 flex flex-wrap items-center gap-x-2 gap-y-1 text-xs text-slate-500 md:hidden">
                                <span class="lg-pill {{ $personPill[$person['status']] }}">{{ $statuses[$person['status']] }}</span>
                                {{ $person['entries'] }} {{ Str::plural('entry', $person['entries']) }}
                            </span>
                        </a>
                        <span class="hidden md:block"><span class="lg-pill {{ $personPill[$person['status']] }}">{{ $statuses[$person['status']] }}</span></span>
                        <span class="hidden text-right text-sm text-slate-600 md:block">{{ $person['entries'] }}</span>
                        <span class="text-right font-bold tabular-nums {{ $totalTone($person['net']) }}">₹{{ number_format(abs($person['net']), 2) }}</span>
                        <span class="text-right">
                            <x-row-actions :title="$friend->name" label="Actions">
                                <x-action-item :href="route('friends.show', $friend)">Open</x-action-item>
                                @if($person['open'] > 0)
                                    <x-action-item :href="route('friends.show', ['friend' => $friend, 'settle' => 1])" note="Pay one or more entries">Settle</x-action-item>
                                @endif
                                @if($friend->is_one_time)
                                    <x-action-item :action="route('friends.save-as-friend', $friend)" note="Adds them to your friends list">Save as friend</x-action-item>
                                @endif
                                <x-action-item :href="route('friends.edit', $friend)">Edit</x-action-item>
                                @if($person['entries'] === 0 && $friend->settlements->isEmpty())
                                    <x-action-item :action="route('friends.destroy', $friend)" method="DELETE" danger :ask="$deleteAsk">Delete</x-action-item>
                                @endif
                            </x-row-actions>
                        </span>
                    </li>
                @empty
                    <li class="p-8 text-center text-sm text-slate-500">{{ $hasFriends ? 'No one matches.' : 'No friends added yet.' }}</li>
                @endforelse
            </ul>
        </div>
    </div>

    <div id="add-friend-modal" class="fixed inset-0 z-50 hidden overflow-y-auto overscroll-contain bg-black/60 p-2 backdrop-blur-sm sm:p-6" onclick="if(event.target === this) this.classList.add('hidden')">
        <div class="flex min-h-full items-center justify-center py-2 sm:py-4">
            <div class="my-auto flex max-h-[calc(100dvh-1rem)] w-full max-w-md flex-col overflow-hidden rounded-2xl border border-slate-200 bg-white p-4 shadow-2xl sm:max-h-[92vh] sm:rounded-3xl sm:p-6" onclick="event.stopPropagation()">
                <div class="mb-4 flex shrink-0 items-center justify-between border-b border-slate-100 pb-3">
                    <h3 class="text-lg font-bold text-slate-900">Add person</h3>
                    <button type="button" onclick="document.getElementById('add-friend-modal').classList.add('hidden')" aria-label="Close" class="p-1 text-2xl font-bold text-slate-400 transition hover:text-slate-600">&times;</button>
                </div>
                <div class="min-h-0 flex-1 overflow-y-auto overscroll-contain pr-1">
                    <form action="{{ route('friends.store') }}" method="POST" class="space-y-4 text-sm">
                        @csrf
                        @include('finance.friends._friend_fields', ['friend' => null])
                        <div class="sticky bottom-0 bg-white pb-1 pt-2">
                            <button type="submit" class="w-full rounded-xl bg-slate-900 py-3 text-sm font-semibold text-white hover:bg-slate-700">Save person</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>

    @if($hasFriends)
        @include('finance.friends._split_modal')
    @endif
</x-app-layout>
