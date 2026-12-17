<x-app-layout title="Approximation">
    @php
        $money = fn (float $amount): string => '₹'.number_format($amount, fmod($amount, 1.0) === 0.0 ? 0 : 2);
        $emptyValues = [
            'book' => 'normal', 'name' => '', 'amount' => '', 'date' => today()->toDateString(), 'category_id' => '', 'personal_category_id' => '',
            'payment_method' => $paymentMethods->first() ?? 'Cash', 'done_by' => 'Me', 'my_part' => $myPartDefault, 'notes' => '',
        ];
        $keyOf = fn ($expense): string => \App\Services\ApproximateExpenseService::bookOf($expense).'-'.$expense->id;
        $valuesOf = function ($expense) use ($myPartDefault): string {
            $isPersonal = \App\Services\ApproximateExpenseService::bookOf($expense) === 'personal';

            return json_encode([
                'book' => $isPersonal ? 'personal' : 'normal',
                'name' => $expense->description,
                'amount' => (float) $expense->amount,
                'date' => $expense->date->toDateString(),
                'category_id' => $isPersonal ? '' : $expense->category_id,
                'personal_category_id' => $isPersonal ? $expense->category_id : '',
                'payment_method' => $expense->payment_method,
                'done_by' => $isPersonal ? ($expense->done_by ?: 'Me') : 'Me',
                'my_part' => $isPersonal && $expense->myPart() > 0 ? $expense->myPartChoice() : $myPartDefault,
                'notes' => $expense->notes,
            ]);
        };
        $realUrl = fn ($expense, string $book): string => route($book === 'personal' ? 'personal-expenses.create' : 'expenses.create', ['approx' => $keyOf($expense)]);
        $doers = $familyMembers->merge($waiting->map(fn ($expense) => $expense->done_by ?? null)->filter())->reject(fn (string $name): bool => strcasecmp($name, 'Me') === 0)->unique()->values();
        $methods = $paymentMethods->merge($waiting->pluck('payment_method')->filter())->unique()->values();
    @endphp
    <div class="space-y-5" data-recurring>
        <div class="flex flex-wrap items-end justify-between gap-3">
            <div>
                <h1 class="text-2xl font-bold text-slate-900">Approximation</h1>
                <p class="text-sm text-slate-500">Expenses you don't know the exact amount of. They count in your totals as "Approx" until you make them real.</p>
            </div>
            <button type="button" class="w-full cursor-pointer rounded-xl bg-slate-900 px-4 py-2.5 text-center text-sm font-semibold text-white hover:bg-slate-700 sm:w-auto" data-rec-open="approx" data-action="{{ route('approximations.store') }}" data-name="Add approximate expense" data-values="{{ json_encode($emptyValues) }}">+ Add approximate</button>
        </div>

        <div class="grid grid-cols-2 gap-3">
            <div class="rc-stat"><p>Normal, about</p><b>{{ $money($normalTotal) }}</b></div>
            <div class="rc-stat"><p>Personal, about</p><b>{{ $money($personalTotal) }}</b></div>
        </div>

        <section class="rc-card" aria-label="Waiting for the real amount">
            <div class="rc-card-head"><h2>Waiting for the real amount</h2></div>
            @if($waiting->isEmpty())
                <p class="p-8 text-center text-sm text-slate-500">Nothing here. Add an expense when you only know about how much it was.</p>
            @else
                <table class="rc rc-up">
                    <thead><tr><th class="rc-w-next">Date</th><th>Name</th><th class="rc-w-l">Kind</th><th class="rc-num rc-w-m">Amount</th><th class="rc-w-act2"><span class="sr-only">Actions</span></th></tr></thead>
                    <tbody>
                        @foreach($waiting as $expense)
                            @php
                                $book = \App\Services\ApproximateExpenseService::bookOf($expense);
                                $other = $book === 'normal' ? 'personal' : 'normal';
                                $name = $expense->description ?: 'Expense';
                            @endphp
                            <tr>
                                <td data-l="Date"><span>{{ $expense->date->format('d M Y') }}</span></td>
                                <td class="rc-name">
                                    <span>{{ $name }}</span>
                                    <small>{{ collect([$expense->category?->label, $expense->payment_method, $expense->notes])->filter()->implode(' · ') }}</small>
                                </td>
                                <td data-l="Kind"><span>{{ ucfirst($book) }}@if($book === 'personal')<small>Paid by {{ $expense->paidByLabel() }}{{ match ($expense->myPartChoice()) { 'adjustment' => ', as an adjustment', 'expense' => ', also a normal expense', default => '' } }}</small>@endif</span></td>
                                <td class="rc-num" data-l="Amount"><b>about {{ $money($expense->totalAmount()) }}</b></td>
                                <td class="rc-act">
                                    <div class="rc-do">
                                        <a href="{{ $realUrl($expense, $book) }}" class="ra-btn" aria-label="Make it real: {{ $name }}">Make it real</a>
                                        <x-row-actions label="More" :title="$name">
                                            <x-action-item :href="$realUrl($expense, $other)" :note="'Now '.$book.'. You pick the category again'">Make it real as {{ $other }}</x-action-item>
                                            <x-action-item data-rec-open="approx" :data-action="route('approximations.update', $keyOf($expense))" data-name="Edit approximate expense" :data-values="$valuesOf($expense)">Edit</x-action-item>
                                            <x-action-item :action="route('approximations.destroy', $keyOf($expense))" method="DELETE" danger :ask="[
                                                'title' => 'Delete '.$name.'?', 'message' => 'About '.$money($expense->totalAmount()).' leaves your totals.', 'field' => 'confirmed',
                                                'choices' => [['value' => '1', 'label' => 'Delete', 'detail' => 'It cannot be brought back.', 'tone' => 'danger']],
                                            ]">Delete</x-action-item>
                                        </x-row-actions>
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif
        </section>

        @if($done->isNotEmpty())
            <section class="rc-card" aria-label="Made real">
                <div class="rc-card-head"><h2>Made real</h2><p>The last {{ $done->count() === 1 ? 'one' : $done->count() }}</p></div>
                <table class="rc rc-up">
                    <thead><tr><th class="rc-w-next">Date</th><th>Name</th><th class="rc-num rc-w-m">Approx</th><th class="rc-num rc-w-m">Actual</th><th class="rc-num rc-w-l">Difference</th></tr></thead>
                    <tbody>
                        @foreach($done as $expense)
                            @php
                                $book = \App\Services\ApproximateExpenseService::bookOf($expense);
                                $difference = round($expense->totalAmount() - (float) $expense->approx_amount, 2);
                            @endphp
                            <tr>
                                <td data-l="Date"><span>{{ $expense->date->format('d M Y') }}</span></td>
                                <td class="rc-name">
                                    <a href="{{ route($book === 'personal' ? 'personal-expenses.show' : 'expenses.show', $expense) }}">{{ $expense->description ?: 'Expense' }}</a>
                                    <small>{{ ucfirst($book) }}{{ $expense->category ? ' · '.$expense->category->label : '' }}</small>
                                </td>
                                <td class="rc-num" data-l="Approx"><span>{{ $money((float) $expense->approx_amount) }}</span></td>
                                <td class="rc-num" data-l="Actual"><b>{{ $money($expense->totalAmount()) }}</b></td>
                                <td class="rc-num" data-l="Difference"><span>{{ $difference === 0.0 ? 'Exact' : $money(abs($difference)).($difference > 0 ? ' more' : ' less') }}</span></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </section>
        @endif

        <dialog id="rec-approx" class="bulk-dialog" aria-labelledby="rec-approx-title">
            <form method="POST" action="" novalidate data-rec-plan>
                @csrf
                <div class="bulk-dialog-head">
                    <h2 id="rec-approx-title" data-rec-name></h2>
                    <button type="button" class="bulk-x" data-rec-close aria-label="Close">&times;</button>
                </div>
                <label><span class="bulk-label">Kind</span>
                    <select name="book" data-native class="bulk-field mt-1">
                        @foreach(\App\Services\ApproximateExpenseService::BOOKS as $book => $kind)
                            <option value="{{ $book }}">{{ $kind }}</option>
                        @endforeach
                    </select>
                </label>
                <label><span class="bulk-label">Name</span><input type="text" name="name" required maxlength="255" class="bulk-field mt-1" autocomplete="off" placeholder="e.g. Vegetables"></label>
                <div class="grid grid-cols-2 gap-3">
                    <label><span class="bulk-label">About how much</span><input type="text" inputmode="decimal" name="amount" required class="bulk-field mt-1" autocomplete="off" placeholder="0.00"></label>
                    <label><span class="bulk-label">Date</span><input type="date" name="date" required class="bulk-field mt-1"></label>
                </div>
                @foreach(['normal' => ['category_id', $categories], 'personal' => ['personal_category_id', $personalCategories]] as $book => [$field, $options])
                    <div data-plan-book="{{ $book }}" data-plan-needs="{{ $field }}">
                        <span class="bulk-label">Category</span>
                        <select name="{{ $field }}" class="bulk-field mt-1" aria-label="Category">
                            <option value="">Choose</option>
                            <x-category-options :categories="$options" />
                        </select>
                    </div>
                @endforeach
                <div data-plan-book="personal">
                    <div class="grid grid-cols-2 gap-3">
                        <label><span class="bulk-label">Paid by</span>
                            <select name="done_by" data-native class="bulk-field mt-1">
                                <option value="Me">Me</option>
                                @foreach($doers as $member)
                                    <option value="{{ $member }}">{{ $member }}</option>
                                @endforeach
                            </select>
                        </label>
                        <label data-plan-mine><span class="bulk-label">My part</span>
                            <select name="my_part" data-native class="bulk-field mt-1">
                                <option value="adjustment">Adjustment</option>
                                <option value="expense">Also a normal expense</option>
                                <option value="none">Only save it here</option>
                            </select>
                        </label>
                    </div>
                </div>
                <label><span class="bulk-label">Payment method</span>
                    <select name="payment_method" data-native class="bulk-field mt-1">
                        @foreach($methods as $method)
                            <option value="{{ $method }}">{{ $method }}</option>
                        @endforeach
                    </select>
                </label>
                <label><span class="bulk-label">Note <small>optional</small></span><input type="text" name="notes" maxlength="1000" class="bulk-field mt-1" autocomplete="off"></label>
                <div class="bulk-dialog-foot">
                    <button type="button" class="bulk-btn" data-rec-close>Cancel</button>
                    <button type="submit" class="bulk-btn rec-dark">Save</button>
                </div>
            </form>
        </dialog>
    </div>
</x-app-layout>
