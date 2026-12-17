{{-- Add or change a recurring item, in the .xf form style. resources/js/recurring.js shows the parts that
     fit the choices: a category with subcategories asks timing and amount for each one. --}}
@php
    $isEdit = $mark !== null;
    $pageTitle = App\Http\Controllers\RecurringController::TITLES[$book];
    $hasCategories = $book !== 'income';
    $match = old('match', $values['match']);
    $config = [
        'facts' => $categoryFacts,
        'bySubcategory' => ! $isEdit,
        'old' => (object) (old('subs') ?? []),
        'together' => old('match') !== null && ! old('by_subcategory'),
    ];
@endphp
<x-app-layout :title="$isEdit ? 'Edit '.$mark->name : 'Add recurring'">
    <div class="mx-auto max-w-3xl space-y-3" data-recurring>
        <x-form-header :back="route('recurring.index', $book)" :back-label="'Back to '.$pageTitle" :title="$isEdit ? 'Edit '.$mark->name : 'Add '.lcfirst($pageTitle)" :subtitle="$isEdit ? null : 'Entries with the same description join it by themselves.'" />

        <form method="POST" action="{{ $isEdit ? route('recurring.update', $mark) : route('recurring.store', $book) }}" class="xf" autocomplete="off" novalidate data-rec-form data-config="{{ json_encode($config) }}">
            @csrf
            @if($isEdit)
                @method('PUT')
            @endif
            @foreach($keys as $key)
                <input type="hidden" name="keys[]" value="{{ $key }}">
            @endforeach

            @if($hasCategories)
                <div class="xf-sec">
                    <div class="xf-l">What repeats</div>
                    <div class="rc-seg" role="radiogroup" aria-label="What repeats">
                        <label><input type="radio" name="match" value="item" @checked($match === 'item')><span>One thing, by its description</span></label>
                        <label><input type="radio" name="match" value="category" @checked($match === 'category')><span>Everything in a category</span></label>
                    </div>
                </div>
            @endif

            <div class="xf-sec">
                <div class="xf-grid">
                    <div class="xf-f" data-rec-name-field>
                        <div class="xf-l">Name</div>
                        <input type="text" name="name" maxlength="255" class="xf-inp" aria-label="Name" value="{{ old('name', $values['name']) }}" placeholder="{{ $hasCategories ? 'e.g. Broadband bill' : 'e.g. Salary' }}">
                        <p class="xf-hint">The same as the description you enter. Month names and years do not matter.</p>
                    </div>
                    @if($hasCategories)
                        <div class="xf-f">
                            <div class="xf-l"><span>Category <span class="xf-opt" data-rec-optional>optional</span></span></div>
                            <select name="category_id" class="xf-inp" aria-label="Category">
                                <option value="">Choose</option>
                                <x-category-options :categories="$categories" :selected="old('category_id', $values['category_id'])" />
                            </select>
                        </div>
                    @endif
                </div>
            </div>

            <div class="xf-sec" data-rec-one>
                <div class="xf-grid xf-g3">
                    <div class="xf-f">
                        <div class="xf-l">How often</div>
                        <x-recurring.timing-select :value="old('timing', $values['timing'])" class="xf-inp" />
                    </div>
                    <div class="xf-f">
                        <div class="xf-l">Usual amount <span class="xf-opt">optional</span></div>
                        <div class="xf-money"><input type="text" inputmode="decimal" name="usual_amount" class="xf-inp" aria-label="Usual amount" value="{{ old('usual_amount', $values['usual_amount']) }}" placeholder="0.00"></div>
                    </div>
                    <div class="xf-f" data-rec-next>
                        <div class="xf-l">Next date <span class="xf-opt">optional</span></div>
                        <input type="date" name="next_date" class="xf-inp" aria-label="Next date" value="{{ old('next_date', $values['next_date']) }}">
                    </div>
                </div>
                @if($guess)
                    <p class="xf-hint">{{ $guess['times'] }} entries, about every {{ $guess['gap'] === 1 ? 'day' : $guess['gap'].' days' }}.</p>
                @endif
                <p class="xf-hint" data-rec-next>Leave the next date empty to work it out from your entries.</p>
            </div>

            @if($hasCategories && ! $isEdit)
                <input type="hidden" name="by_subcategory" value="0">
                <div class="xf-sec hidden" data-rec-subs>
                    <div class="xf-l">Inside this category</div>
                    <div class="rc-seg" role="radiogroup" aria-label="How to track this category">
                        <label><input type="radio" name="sub_mode" value="each" @checked(! $config['together'])><span>Each one by itself</span></label>
                        <label><input type="radio" name="sub_mode" value="together" @checked($config['together'])><span>All together</span></label>
                    </div>
                    <div class="mt-4" data-rec-sub-rows data-fe-for="subs"></div>
                </div>
                <template data-rec-sub-row>
                    <div class="rc-sub">
                        <label class="rc-sub-name"><input type="checkbox" value="1" data-s="on" class="bulk-check"><span><b></b><small></small></span></label>
                        <x-recurring.timing-select name="" value="1 month" data-s="timing" class="xf-inp xf-sm" />
                        <input type="text" inputmode="decimal" data-s="usual_amount" class="xf-inp xf-sm" placeholder="Usual ₹" aria-label="Usual amount">
                        <input type="date" data-s="next_date" class="xf-inp xf-sm" aria-label="Next date" title="Next date (optional)">
                    </div>
                </template>
            @endif

            <div class="xf-save">
                <span class="xf-keys"><kbd>Ctrl</kbd>+<kbd>Enter</kbd> save</span>
                <a href="{{ route('recurring.index', $book) }}" class="xf-btn big">Cancel</a>
                <button type="submit" class="xf-btn pri">{{ $isEdit ? 'Save' : 'Track' }}</button>
            </div>
        </form>

        @include('finance.recurring._dialogs')
    </div>
</x-app-layout>
