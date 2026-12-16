@props([
    'type',
    'status' => 'active',
    'resultCount' => 0,
    'resultTotal' => 0,
    'categories',
    'personalCategories' => null,
    'groups',
    'familyMembers' => null,
])
{{--
    The strip above the Expenses and Personal expenses tables: tick rows, then change, group or
    delete them. Its siblings (result of the last action, strip, dialog) sit directly in the table
    card so the strip can stay on screen while scrolling. See resources/js/bulk-actions.js.
--}}
@php
    $isPersonal = $type === 'personal';
    $isArchived = $status === 'archived';
    $routes = $isPersonal ? 'personal-expenses' : 'expenses';
    $result = session('bulk_result');
    $result = ($result['type'] ?? null) === $type ? $result : null;
    $mains = $categories->whereNull('parent_id')->whereNull('merged_into_id')
        ->reject(fn ($category): bool => (bool) $category->is_voluntary)
        ->sortBy(fn ($category): string => mb_strtolower($category->name))->values();
    $asList = fn ($list) => collect($list)->whereNull('merged_into_id')
        ->map(fn ($category): array => ['id' => $category->id, 'name' => $category->name, 'parent_id' => $category->parent_id, 'voluntary' => (bool) $category->is_voluntary])
        ->values();
    $config = [
        'previewUrl' => route($routes.'.bulk.preview'),
        'applyUrl' => route($routes.'.bulk.apply'),
        'status' => $isArchived ? 'archived' : 'active',
        'resultCount' => (int) $resultCount,
        'resultTotal' => round((float) $resultTotal, 2),
        'filters' => (object) request()->except(['page', 'status']),
        'categories' => $asList($categories)->reject(fn (array $category): bool => $category['voluntary'])->values(),
        'personalCategories' => $personalCategories === null ? [] : $asList($personalCategories),
    ];
@endphp

@if($result)
    <div class="bulk-result" data-bulk-result role="status">
        <div class="bulk-result-head">
            <strong>{{ $result['message'] }}</strong>
            @if($result['undo'])
                <form action="{{ route($routes.'.bulk.undo', $result['undo']) }}" method="POST">
                    @csrf
                    <button type="submit" class="bulk-btn">↶ Undo</button>
                </form>
            @endif
            <button type="button" class="bulk-x" data-bulk-dismiss aria-label="Dismiss">&times;</button>
        </div>
        @if($result['skipped'])
            <p class="bulk-result-note">{{ count($result['skipped']) }} left out:</p>
            <ul class="bulk-list">
                @foreach($result['skipped'] as $line)
                    <li><span>{{ $line['label'] }}</span><em>{{ $line['reason'] }}</em></li>
                @endforeach
            </ul>
        @endif
    </div>
@endif

<div class="bulk-bar {{ $isPersonal ? 'is-personal' : '' }}" data-bulk-bar>
    <script type="application/json" data-bulk-config>@json($config)</script>

    <div class="bulk-idle" data-bulk-idle>
        <label class="bulk-all bulk-phone-only">
            <input type="checkbox" class="bulk-check" data-bulk-all aria-label="Select every row on this page">
            <span>All</span>
        </label>
        <span>{{ $isArchived ? 'Tick rows to restore or delete them.' : 'Tick rows to change, group or delete them.' }}</span>
    </div>

    <div class="bulk-active hidden" data-bulk-active>
        <div class="bulk-summary">
            <strong data-bulk-summary aria-live="polite"></strong>
            <button type="button" class="bulk-link hidden" data-bulk-select-results></button>
        </div>
        <div class="bulk-actions">
            @if($isArchived)
                <button type="button" class="bulk-btn is-primary" data-bulk-action="restore">Restore</button>
                <button type="button" class="bulk-btn is-danger" data-bulk-action="delete">Delete permanently</button>
            @else
                <button type="button" class="bulk-btn is-primary" data-bulk-action="category">Change category</button>
                <button type="button" class="bulk-btn bulk-desk-only" data-bulk-action="group">Group</button>
                <x-row-actions label="More" title="More actions">
                    <x-action-item class="bulk-phone-only" data-bulk-action="group">Group</x-action-item>
                    <x-action-item data-bulk-action="add_to_group">Add to an existing group</x-action-item>
                    <x-action-item data-bulk-action="settle">Settle</x-action-item>
                    <x-action-item data-bulk-action="reopen">Reopen</x-action-item>
                    <x-action-item data-bulk-action="archive" note="Keeps them, out of the totals">Archive</x-action-item>
                    <x-action-item data-bulk-action="classification">Change classification</x-action-item>
                    <x-action-item data-bulk-action="statement">Create statement</x-action-item>
                    @if($isPersonal)
                        <x-action-item data-bulk-action="done">Change Done by / Done to</x-action-item>
                        <x-action-item data-bulk-action="record_normal" note="One linked entry each in Expenses">Record as normal expense</x-action-item>
                    @endif
                    <x-action-item class="bulk-phone-only" danger data-bulk-action="delete">Delete</x-action-item>
                </x-row-actions>
                <button type="button" class="bulk-btn is-danger bulk-desk-only" data-bulk-action="delete">Delete</button>
            @endif
            <button type="button" class="bulk-btn is-plain" data-bulk-clear>Clear</button>
        </div>
    </div>
</div>

<dialog id="bulk-dialog" class="bulk-dialog {{ $isPersonal ? 'is-personal' : '' }}" aria-labelledby="bulk-title">
    <form data-bulk-form>
        <div class="bulk-dialog-head">
            <h2 id="bulk-title" data-bulk-title></h2>
            <button type="button" class="bulk-x" data-bulk-close aria-label="Close">&times;</button>
        </div>
        <p class="bulk-count" data-bulk-count></p>

        <fieldset data-bulk-for="category" disabled hidden>
            <div class="bulk-now">
                <span class="bulk-label">Now in</span>
                <ul class="bulk-list" data-bulk-now></ul>
            </div>
            <label for="bulk-category" class="bulk-label">Category</label>
            <select id="bulk-category" name="category_id" class="bulk-field" data-fe-label="Category" data-ss-stay required>
                <option value="">Choose a category</option>
                @foreach($mains as $category)
                    <option value="{{ $category->id }}">{{ $category->name }}</option>
                @endforeach
            </select>
            <label for="bulk-subcategory" class="bulk-label">Subcategory</label>
            <select id="bulk-subcategory" name="subcategory" class="bulk-field" data-fe-label="Subcategory" data-ss-stay>
                <option value="">None, keep on main</option>
            </select>
            <div data-bulk-new hidden>
                <label for="bulk-new-subcategory" class="bulk-label">Name of the new subcategory</label>
                <input id="bulk-new-subcategory" type="text" name="new_subcategory" class="bulk-field" maxlength="80" autocomplete="off">
            </div>
            <label for="bulk-classification" class="bulk-label">Classification <small>optional</small></label>
            <select id="bulk-classification" name="classification" class="bulk-field" data-ss-stay>
                <option value="">Leave as it is</option>
                <option value="necessary">Necessary</option>
                <option value="unwanted">Unwanted</option>
                <option value="emergency">Emergency</option>
            </select>
            @if(! $isPersonal && $personalCategories !== null)
                <div data-bulk-copies hidden>
                    <label for="bulk-personal-category" class="bulk-label">Category in Personal</label>
                    <p class="bulk-hint" data-bulk-copies-note></p>
                    <select id="bulk-personal-category" name="personal_category_id" class="bulk-field" data-ss-stay>
                        <option value="">Leave as it is</option>
                        <x-category-options :categories="$personalCategories" />
                    </select>
                </div>
            @endif
        </fieldset>

        <fieldset data-bulk-for="classification" disabled hidden>
            <label for="bulk-only-classification" class="bulk-label">Classification</label>
            <select id="bulk-only-classification" name="classification" class="bulk-field" data-fe-label="Classification" required>
                <option value="">Choose one</option>
                <option value="necessary">Necessary</option>
                <option value="unwanted">Unwanted</option>
                <option value="emergency">Emergency</option>
            </select>
        </fieldset>

        <fieldset data-bulk-for="group" disabled hidden>
            <label for="bulk-group-name" class="bulk-label">Group name <small>optional</small></label>
            <input id="bulk-group-name" type="text" name="name" class="bulk-field" maxlength="255" autocomplete="off">
        </fieldset>

        <fieldset data-bulk-for="add_to_group" disabled hidden>
            <label for="bulk-group-id" class="bulk-label">Group</label>
            <select id="bulk-group-id" name="group_id" class="bulk-field" data-fe-label="Group" required>
                <option value="">{{ $groups->isEmpty() ? 'No groups yet' : 'Choose a group' }}</option>
                @foreach($groups as $group)
                    <option value="{{ $group->id }}">{{ $group->name }}</option>
                @endforeach
            </select>
        </fieldset>

        <fieldset data-bulk-for="statement" disabled hidden>
            <label for="bulk-statement-title" class="bulk-label">Title <small>optional</small></label>
            <input id="bulk-statement-title" type="text" name="title" class="bulk-field" maxlength="255" autocomplete="off">
        </fieldset>

        @if($isPersonal)
            <fieldset data-bulk-for="done" disabled hidden>
                <label for="bulk-done-by" class="bulk-label">Done by</label>
                <select id="bulk-done-by" name="done_by" class="bulk-field">
                    <option value="">Leave as it is</option>
                    <option value="Me">Me</option>
                    @foreach($familyMembers as $member)
                        <option value="{{ $member->name }}">{{ $member->name }}</option>
                    @endforeach
                </select>
                <label for="bulk-done-to" class="bulk-label">Done to</label>
                <select id="bulk-done-to" name="done_to" class="bulk-field">
                    <option value="">Leave as it is</option>
                    <option value="__none__">None / Self</option>
                    <option value="Me">Me (Self)</option>
                    <option value="Family (all)">Family (all)</option>
                    @foreach($familyMembers as $member)
                        <option value="{{ $member->name }}">{{ $member->name }}</option>
                    @endforeach
                </select>
            </fieldset>
        @endif

        <fieldset data-bulk-for="delete" disabled hidden>
            <div data-bulk-whole hidden class="bulk-choice" data-fe-anchor>
                <p data-bulk-whole-note></p>
                <label><input type="radio" name="group_mode" value="delete" required data-fe-label="Group" data-fe-msg="Choose what happens to the whole group."> <span data-bulk-whole-delete></span></label>
                <label><input type="radio" name="group_mode" value="ungroup"> <span>Only ungroup</span></label>
            </div>
        </fieldset>

        <p class="bulk-hint" data-bulk-note></p>
        <div data-bulk-skipped hidden>
            <p class="bulk-label" data-bulk-skipped-title></p>
            <ul class="bulk-list" data-bulk-skipped-list></ul>
        </div>

        <p class="fe-summary" data-fe-summary role="alert"></p>
        <div class="bulk-dialog-foot">
            <button type="button" class="bulk-btn" data-bulk-close>Cancel</button>
            <button type="submit" class="bulk-btn is-primary" data-bulk-submit></button>
        </div>
    </form>
</dialog>
