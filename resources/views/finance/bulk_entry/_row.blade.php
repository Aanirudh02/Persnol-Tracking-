{{--
    One sheet row: the cells and, under them, its options drawer.
    Fields of the other row types are disabled (never sent) and hidden; resources/js/bulk-entry.js
    switches them when the row's type changes. The server drops them too.
--}}
@php
    $name = fn (string $field): string => "rows[{$index}][{$field}]";
    $fieldError = fn (string $field): bool => $errors->has("rows.{$index}.{$field}");
    $cell = fn (string $field): string => 'bk-inp'.($fieldError($field) ? ' bk-bad' : '');
    $rowErrors = collect($errors->getMessages())
        ->filter(fn (array $messages, string $key): bool => str_starts_with($key, "rows.{$index}."))
        ->map(fn (array $messages): string => $messages[0])
        ->implode(' ');
    $for = fn (string ...$types): string => in_array($rowType, $types, true) ? '' : 'hidden';
    $off = fn (string ...$types): string => in_array($rowType, $types, true) ? '' : 'disabled';
    $category = (string) ($row['category_id'] ?? '');
    $source = $row['source'] ?? $defaultSource;
    $doneBy = $row['done_by'] ?? 'Me';
    $doneTo = $row['done_to'] ?? '';
    $peopleNames = collect($familyMembers)->pluck('name')->all();
    $letters = ['expense' => 'E', 'personal' => 'P', 'income' => 'I'];
@endphp
<tbody data-row data-type="{{ $rowType }}" @if($rowErrors) data-server-error="{{ $rowErrors }}" @endif>
    <tr class="bk-data">
        <td class="bk-num" data-bk="number"></td>
        <td class="bk-col-type">
            <input type="hidden" name="{{ $name('type') }}" value="{{ $rowType }}" data-field="type">
            <button type="button" class="bk-t bk-t-{{ $rowType }}" data-nav data-cell="type" title="Press E, P or I">{{ $letters[$rowType] }}</button>
        </td>
        <td class="bk-c-date"><input type="date" name="{{ $name('date') }}" value="{{ $row['date'] ?? now()->toDateString() }}" data-field="date" data-cell="date" class="{{ $cell('date') }}"></td>
        <td class="bk-c-desc"><input type="text" name="{{ $name('description') }}" value="{{ $row['description'] ?? '' }}" maxlength="255" data-field="description" data-cell="description" placeholder="{{ $rowType === 'income' ? 'Details (optional)' : 'What was it?' }}" class="{{ $cell('description') }}"></td>
        <td class="bk-c-cat">
            <select name="{{ $name('category_id') }}" data-for="expense" data-field="expense_category" data-cell="category" aria-label="Category" class="{{ $cell('category_id') }} {{ $for('expense') }}" {{ $off('expense') }}>
                <option value="">Pick category</option>
                @foreach($categoriesByType['expense'] as $option)
                    <option value="{{ $option['id'] }}" @if($option['parent_id']) data-parent-id="{{ $option['parent_id'] }}" @endif @selected($rowType === 'expense' && $category === (string) $option['id'])>{{ $option['name'] }}</option>
                @endforeach
            </select>
            <select name="{{ $name('category_id') }}" data-for="personal" data-field="personal_category" data-cell="category" aria-label="Category" class="{{ $cell('category_id') }} {{ $for('personal') }}" {{ $off('personal') }}>
                <option value="">Pick category</option>
                @foreach($categoriesByType['personal'] as $option)
                    <option value="{{ $option['id'] }}" @if($option['parent_id']) data-parent-id="{{ $option['parent_id'] }}" @endif @selected($rowType === 'personal' && $category === (string) $option['id'])>{{ $option['name'] }}</option>
                @endforeach
            </select>
            <select name="{{ $name('source') }}" data-for="income" data-field="source" data-cell="category" aria-label="Source" class="{{ $cell('source') }} {{ $for('income') }}" {{ $off('income') }}>
                @foreach(in_array($source, $incomeSources, true) ? $incomeSources : [$source, ...$incomeSources] as $option)
                    <option value="{{ $option }}" @selected($source === $option)>{{ $option }}</option>
                @endforeach
            </select>
        </td>
        <td class="bk-c-amt"><input type="number" step="0.01" min="0" name="{{ $name('amount') }}" value="{{ $row['amount'] ?? '' }}" data-field="amount" data-cell="amount" placeholder="0.00" inputmode="decimal" class="{{ $cell('amount') }} bk-amt"></td>
        <td class="bk-c-pay">
            <select name="{{ $name('payment_method') }}" data-field="payment_method" data-cell="pay" aria-label="Method" class="{{ $cell('payment_method') }}">
                @foreach($paymentMethods as $method)
                    <option value="{{ $method }}" @selected(($row['payment_method'] ?? $paymentMethods[0]) === $method)>{{ $method }}</option>
                @endforeach
            </select>
        </td>
        <td class="bk-col-tally">
            <select name="{{ $name('tally_mode') }}" data-for="income" data-field="tally_mode" data-cell="tally" aria-label="Tally (income)" class="{{ $cell('tally_mode') }} {{ $for('income') }}" {{ $off('income') }}>
                @foreach(['tally_current' => 'Tally current expenses', 'tally_future' => 'Tally for future', 'separate' => 'Standalone'] as $mode => $label)
                    <option value="{{ $mode }}" @selected(($row['tally_mode'] ?? 'tally_current') === $mode)>{{ $label }}</option>
                @endforeach
            </select>
            <span data-for="expense personal" class="bk-na {{ $for('expense', 'personal') }}">—</span>
        </td>
        <td class="bk-c-opt"><button type="button" class="bk-obtn" data-nav data-cell="opt" title="Options (Alt+O)">⋯</button></td>
        <td class="bk-c-x"><button type="button" class="bk-x" data-remove tabindex="-1" title="Remove row (Alt+Backspace)" aria-label="Remove row">&times;</button></td>
    </tr>
    <tr class="bk-drawer hidden">
        <td colspan="10">
            <div class="bk-drw">
                <label class="bk-f">Time <input type="time" name="{{ $name('time') }}" value="{{ $row['time'] ?? '' }}" data-field="time" class="{{ $cell('time') }} bk-w-time"></label>

                <label class="bk-f {{ $for('expense') }}" data-for="expense">
                    <input type="checkbox" name="{{ $name('is_unlogged') }}" value="1" data-field="is_unlogged" @checked(($row['is_unlogged'] ?? '') === '1') {{ $off('expense') }}>
                    Unlogged (forgotten)
                </label>
                <label class="bk-f {{ $for('expense') }}" data-for="expense">
                    Change received
                    <input type="number" step="0.01" min="0" name="{{ $name('change_received') }}" value="{{ $row['change_received'] ?? '' }}" data-field="change_received" placeholder="0.00" class="{{ $cell('change_received') }} bk-w-num" {{ $off('expense') }}>
                </label>
                <span class="bk-f {{ $for('expense') }}" data-for="expense">
                    came back by
                    <select name="{{ $name('change_method') }}" data-field="change_method" aria-label="Change came back by" class="{{ $cell('change_method') }} bk-w-sel" {{ $off('expense') }}>
                        <option value="">Same way</option>
                        @foreach($paymentMethods as $method)
                            <option value="{{ $method }}" @selected(($row['change_method'] ?? '') === $method)>{{ $method }}</option>
                        @endforeach
                    </select>
                </span>

                <span class="bk-f {{ $for('personal') }}" data-for="personal">
                    Done by
                    <select name="{{ $name('done_by') }}" data-field="done_by" aria-label="Done by" class="{{ $cell('done_by') }} bk-w-sel" {{ $off('personal') }}>
                        <option value="Me">Me</option>
                        @if(! in_array($doneBy, ['Me', ...$peopleNames], true))
                            <option value="{{ $doneBy }}" selected>{{ $doneBy }}</option>
                        @endif
                        @foreach($familyMembers as $member)
                            <option value="{{ $member['name'] }}" @selected($doneBy === $member['name'])>{{ $member['label'] }}</option>
                        @endforeach
                    </select>
                </span>
                <span class="bk-f {{ $for('personal') }}" data-for="personal">
                    Done to
                    <select name="{{ $name('done_to') }}" data-field="done_to" aria-label="Done to" class="{{ $cell('done_to') }} bk-w-sel" {{ $off('personal') }}>
                        <option value="">None / Self</option>
                        <option value="Me" @selected($doneTo === 'Me')>Me (Self)</option>
                        <option value="Family (all)" @selected($doneTo === 'Family (all)')>Family (all)</option>
                        @if($doneTo !== '' && ! in_array($doneTo, ['Me', 'Family (all)', ...$peopleNames], true))
                            <option value="{{ $doneTo }}" selected>{{ $doneTo }}</option>
                        @endif
                        @foreach($familyMembers as $member)
                            <option value="{{ $member['name'] }}" @selected($doneTo === $member['name'])>{{ $member['label'] }}</option>
                        @endforeach
                    </select>
                </span>
                <label class="bk-f {{ $for('personal') }}" data-for="personal">
                    <input type="hidden" name="{{ $name('add_to_main') }}" value="0" {{ $off('personal') }}>
                    <input type="checkbox" name="{{ $name('add_to_main') }}" value="1" data-field="add_to_main" @checked(($row['add_to_main'] ?? '1') === '1') {{ $off('personal') }}>
                    Add to main expenses
                </label>

                <label class="bk-f {{ $for('income') }}" data-for="income">
                    <input type="checkbox" name="{{ $name('keep_separate') }}" value="1" data-field="keep_separate" @checked(($row['keep_separate'] ?? '') === '1') {{ $off('income') }}>
                    Don't carry to next day
                </label>
                @if($categoriesByType['income'] !== [])
                    <span class="bk-f {{ $for('income') }}" data-for="income">
                        Income category
                        <select name="{{ $name('category_id') }}" data-field="income_category" aria-label="Income category" class="{{ $cell('category_id') }} bk-w-sel" {{ $off('income') }}>
                            <option value="">None</option>
                            @foreach($categoriesByType['income'] as $option)
                                <option value="{{ $option['id'] }}" @selected($rowType === 'income' && $category === (string) $option['id'])>{{ $option['name'] }}</option>
                            @endforeach
                        </select>
                    </span>
                @endif
            </div>
        </td>
    </tr>
</tbody>
