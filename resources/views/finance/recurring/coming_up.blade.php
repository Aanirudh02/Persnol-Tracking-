<x-app-layout title="Coming up">
    @php
        $money = fn (float $amount): string => '₹'.number_format($amount, fmod($amount, 1.0) === 0.0 ? 0 : 2);
        $emptyPlan = ['book' => 'normal', 'name' => '', 'amount' => '', 'due_on' => today()->toDateString(), 'category_id' => '', 'personal_category_id' => '', 'note' => ''];
        $planValues = fn (App\Models\PlannedEntry $planned): string => json_encode([
            ...$planned->only(['book', 'name', 'amount', 'note']),
            'due_on' => $planned->due_on->toDateString(),
            'category_id' => $planned->book === 'normal' ? $planned->bookCategory()?->id : '',
            'personal_category_id' => $planned->book === 'personal' ? $planned->bookCategory()?->id : '',
        ]);
        $deleteAsk = fn (string $name): array => [
            'title' => 'Delete '.$name.'?', 'message' => 'It is only a prediction. No entry is changed.', 'field' => 'confirmed',
            'choices' => [['value' => '1', 'label' => 'Delete', 'detail' => 'It leaves Coming up.', 'tone' => 'danger']],
        ];
    @endphp
    <div class="space-y-5" data-recurring>
        <div class="flex flex-wrap items-end justify-between gap-3">
            <div>
                <h1 class="text-2xl font-bold text-slate-900">Coming up</h1>
                <p class="text-sm text-slate-500">Until {{ $until->format('d M Y') }}, from your past entries and your predictions. Nothing counts as spent until you make it real.</p>
            </div>
            <button type="button" class="w-full cursor-pointer rounded-xl bg-slate-900 px-4 py-2.5 text-center text-sm font-semibold text-white hover:bg-slate-700 sm:w-auto" data-rec-open="plan" data-action="{{ route('planned.store') }}" data-name="Add prediction" data-values="{{ json_encode($emptyPlan) }}">+ Add prediction</button>
        </div>

        @include('finance.recurring._tabs', ['active' => 'coming-up'])

        <div class="grid grid-cols-2 gap-3">
            <div class="rc-stat"><p>To pay, about</p><b class="text-rose-700">{{ $money($to_pay) }}</b></div>
            <div class="rc-stat"><p>To receive, about</p><b class="text-emerald-700">{{ $money($to_receive) }}</b></div>
        </div>

        @foreach(['Coming up' => $rows, 'Later' => $later] as $heading => $list)
            @continue($heading === 'Later' && $list->isEmpty())
            <section class="rc-card" aria-label="{{ $heading }}">
                @if($heading === 'Later')
                    <div class="rc-card-head"><h2>Later</h2><p>Predictions after {{ $until->format('d M Y') }}. Not in the totals above.</p></div>
                @endif
                @if($list->isEmpty())
                    <p class="p-8 text-center text-sm text-slate-500">Nothing is due in the next month. Items you track on the recurring pages and your predictions show here by date.</p>
                @else
                    <div class="rc-scroll">
                        <table class="rc">
                            <thead><tr><th class="rc-w-next">Date</th><th>Name</th><th class="rc-w-l">Kind</th><th class="rc-num rc-w-m">Amount</th><th class="rc-w-act2"><span class="sr-only">Actions</span></th></tr></thead>
                            <tbody>
                                @foreach($list as $row)
                                    @php
                                        $mark = $row['mark'];
                                        $planned = $row['planned'];
                                    @endphp
                                    <tr>
                                        <td data-l="Date"><x-recurring.due :date="$row['date']" /></td>
                                        <td class="rc-name" data-under="{{ $row['amount'] === null ? '' : ($row['about'] ? 'about ' : '').$money($row['amount']) }}">
                                            @if($row['url'])
                                                <a href="{{ $row['url'] }}">{{ $row['name'] }}</a>
                                            @else
                                                <span>{{ $row['name'] }}</span>
                                            @endif
                                            @if($planned?->note)
                                                <small>{{ $planned->note }}</small>
                                            @endif
                                        </td>
                                        <td data-l="Kind"><span>{{ $row['kind'] }}@if($planned)<small>Predicted by you</small>@endif</span></td>
                                        <td class="rc-num" data-l="Amount">
                                            @if($row['amount'] === null)
                                                <span class="text-slate-500">Not known yet</span>
                                            @else
                                                <b class="{{ $row['incoming'] ? 'text-emerald-700' : '' }}">{{ $row['about'] ? 'about ' : '' }}{{ $money($row['amount']) }}</b>
                                            @endif
                                        </td>
                                        <td class="rc-act">
                                            <div class="rc-do">
                                                <a href="{{ $row['add_url'] }}" class="ra-btn" aria-label="{{ $row['add_label'] }}: {{ $row['name'] }}">{{ $row['add_label'] }}</a>
                                                @if($planned)
                                                    <x-row-actions label="More" :title="$row['name']">
                                                        <x-action-item data-rec-open="plan" :data-action="route('planned.update', $planned)" data-name="Edit prediction" :data-values="$planValues($planned)">Edit</x-action-item>
                                                        <x-action-item :action="route('planned.destroy', $planned)" method="DELETE" danger :ask="$deleteAsk($row['name'])">Delete</x-action-item>
                                                    </x-row-actions>
                                                @elseif($mark)
                                                    <x-row-actions label="More" :title="$row['name']">
                                                        <x-action-item :action="route('recurring.skip', $mark)" :note="'Nothing on '.$row['date']->format('d M Y')">Skip this time</x-action-item>
                                                        <x-action-item data-rec-open="pause" :data-action="route('recurring.pause', $mark)" :data-name="$mark->name" data-values="{}" note="Until a day you pick, or until you resume it">Pause</x-action-item>
                                                        <x-action-item data-rec-open="stop" :data-action="route('recurring.stop', $mark)" :data-name="$mark->name" :data-values="json_encode(['stopped_on' => today()->toDateString()])" note="It moves to Stopped with its history">Stop</x-action-item>
                                                        <x-action-item :href="route('recurring.edit', $mark)">Edit</x-action-item>
                                                    </x-row-actions>
                                                @endif
                                            </div>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </section>
        @endforeach

        <div class="space-y-1 text-sm text-slate-500">
            @if($unknown->isNotEmpty())
                <p>Not enough entries yet: @foreach($unknown as $mark)<a href="{{ route('recurring.show', $mark) }}" class="font-semibold text-slate-700 underline">{{ $mark->name }}</a>{{ $loop->last ? '.' : ', ' }}@endforeach</p>
            @endif
            @if($quiet->isNotEmpty())
                <p>May have stopped, so not counted here: @foreach($quiet as $mark)<a href="{{ route('recurring.index', $mark->book) }}" class="font-semibold text-slate-700 underline">{{ $mark->name }}</a>{{ $loop->last ? '.' : ', ' }}@endforeach</p>
            @endif
            <p>Daily, no-fixed-time and paused items are not listed here.</p>
        </div>

        @include('finance.recurring._dialogs')

        <dialog id="rec-plan" class="bulk-dialog" aria-labelledby="rec-plan-title">
            <form method="POST" action="" novalidate data-rec-plan>
                @csrf
                <div class="bulk-dialog-head">
                    <h2 id="rec-plan-title" data-rec-name></h2>
                    <button type="button" class="bulk-x" data-rec-close aria-label="Close">&times;</button>
                </div>
                <label><span class="bulk-label">Type</span>
                    <select name="book" data-native class="bulk-field mt-1">
                        @foreach(App\Services\ComingUpService::KINDS as $book => $kind)
                            <option value="{{ $book }}">{{ $kind }}</option>
                        @endforeach
                    </select>
                </label>
                <label><span class="bulk-label">Name</span><input type="text" name="name" required maxlength="255" class="bulk-field mt-1" autocomplete="off" placeholder="e.g. Bike service"></label>
                <div class="grid grid-cols-2 gap-3">
                    <label><span class="bulk-label">Amount <small>optional</small></span><input type="text" inputmode="decimal" name="amount" class="bulk-field mt-1" autocomplete="off" placeholder="0.00"></label>
                    <label><span class="bulk-label">Date</span><input type="date" name="due_on" required class="bulk-field mt-1"></label>
                </div>
                @foreach(['normal' => ['category_id', $categories], 'personal' => ['personal_category_id', $personalCategories]] as $book => [$field, $options])
                    <div data-plan-book="{{ $book }}">
                        <span class="bulk-label">Category <small>optional</small></span>
                        <select name="{{ $field }}" class="bulk-field mt-1" aria-label="Category">
                            <option value="">Choose later</option>
                            <x-category-options :categories="$options" />
                        </select>
                    </div>
                @endforeach
                <label><span class="bulk-label">Note <small>optional</small></span><input type="text" name="note" maxlength="255" class="bulk-field mt-1" autocomplete="off"></label>
                <div class="bulk-dialog-foot">
                    <button type="button" class="bulk-btn" data-rec-close>Cancel</button>
                    <button type="submit" class="bulk-btn rec-dark">Save</button>
                </div>
            </form>
        </dialog>
    </div>
</x-app-layout>
