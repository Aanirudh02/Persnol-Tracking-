{{-- Expense category manager: Normal | Personal tree, add/edit dialog with colours, drag and drop, move/undo.
     Expects: $expenseCategories, $personalExpenseCategories (tree order, with counts), $user.
     Moves reuse the existing categories.move.preview / categories.move / categories.move.undo routes. --}}
@php
    $categoryTree = app(\App\Services\CategoryTreeService::class);
    $canManageCategory = fn ($category, string $kind): bool => $category->user_id
        ? (int) $category->user_id === (int) $user->id
        : ($kind === 'personal' || $user->isAdmin());
    $canMoveCategory = fn ($category): bool => ($category->user_id ? (int) $category->user_id === (int) $user->id : $user->isAdmin()) && ! $categoryTree->isProtected($category);
    $canArchiveCategory = fn ($category): bool => $category->user_id ? (int) $category->user_id === (int) $user->id : $user->isAdmin();

    $kinds = [
        'expense' => ['label' => 'Normal', 'categories' => $expenseCategories, 'countField' => 'expenses_count', 'dot' => '#6366f1'],
        'personal' => ['label' => 'Personal', 'categories' => $personalExpenseCategories, 'countField' => 'personal_expenses_count', 'dot' => '#ec4899'],
    ];

    $managerData = [];
    foreach ($kinds as $kind => $info) {
        $all = $info['categories'];
        $active = $all->where('is_archived', false);
        $activeMainIds = $active->whereNull('parent_id')->pluck('id')->all();
        $childrenByParent = $active->whereNotNull('parent_id')->groupBy('parent_id');
        $roots = $active->filter(fn ($category) => $category->parent_id === null || ! in_array($category->parent_id, $activeMainIds, true))->values();
        $archived = $all->where('is_archived', true)->whereNull('merged_into_id')->values();
        $names = $all->pluck('name', 'id');
        $managerData[$kind] = [
            'roots' => $roots,
            'childrenByParent' => $childrenByParent,
            'archived' => $archived,
            'names' => $names,
            'merged' => $all->whereNotNull('merged_into_id')->values(),
            'mergeChoices' => $active->reject(fn ($category) => $categoryTree->isProtected($category))
                ->map(fn ($category) => ['id' => $category->id, 'parent' => $category->parent_id, 'name' => $category->name, 'label' => ($category->parent_id ? ($names[$category->parent_id] ?? '').' → ' : '').$category->name])->values(),
            'mainChoices' => $active->filter(fn ($category) => $category->parent_id === null && ! $categoryTree->isProtected($category))
                ->map(fn ($category) => ['id' => $category->id, 'name' => $category->name, 'color' => $category->color ?? $info['dot'], 'siblings' => (int) ($category->children_count ?? 0)])->values(),
            'subCount' => $active->whereNotNull('parent_id')->count(),
        ];
    }

    $reopenDialog = old('_dialog') ? [
        'mode' => old('_dialog'),
        'type' => old('_type'),
        'id' => old('_id'),
        'name' => old('name'),
        'parent' => old('parent_id'),
        'color' => old('color'),
        'link' => old('color_link'),
        'error' => $errors->first('name') ?: ($errors->first('parent_id') ?: $errors->first('color')),
    ] : (session('category_add_another') ? [
        'mode' => 'create',
        'type' => session('category_add_another.type'),
        'parent' => session('category_add_another.parent_id'),
        'link' => session('category_add_another.parent_id') !== null ? 'shade' : null,
    ] : null);
@endphp

<style>
    [data-cat-manager] .cat-dragging { opacity: .4; }
    [data-cat-manager] .cat-drop-ok { border-color: #4f46e5; box-shadow: 0 0 0 3px rgba(79, 70, 229, .18); background: #fafaff; }
    [data-cat-manager] .cat-drop-no { border-color: #e11d48; opacity: .7; }
    [data-cat-manager] .cat-swatch { width: 28px; height: 28px; border-radius: 9999px; border: 2px solid #fff; box-shadow: 0 0 0 1px #cbd5e1; position: relative; padding: 0; cursor: pointer; }
    [data-cat-manager] .cat-swatch[aria-pressed="true"] { box-shadow: 0 0 0 2px #0f172a; }
    [data-cat-manager] .cat-swatch[aria-pressed="true"]::after { content: "✓"; position: absolute; inset: 0; display: grid; place-items: center; color: #fff; font-weight: 800; font-size: 12px; text-shadow: 0 0 2px rgba(0, 0, 0, .5); }
    [data-cat-manager] .cat-swatches { display: grid; grid-template-columns: repeat(8, 28px); gap: 7px; }
    @media (max-width: 480px) { [data-cat-manager] .cat-swatches { grid-template-columns: repeat(6, 28px); } }
</style>

<div data-cat-manager data-kind="expense" class="space-y-4">
    @if(session('category_move_undo'))
        <div class="flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-amber-200 bg-amber-50 px-5 py-3 text-xs text-amber-900">
            <span>{{ session('success') }}</span>
            <form action="{{ route('categories.move.undo', ['type' => session('category_move_undo.type'), 'auditLog' => session('category_move_undo.log')]) }}" method="POST">
                @csrf
                <button type="submit" class="rounded-xl bg-amber-600 hover:bg-amber-700 px-4 py-2 font-bold text-white cursor-pointer">Undo this move</button>
            </form>
        </div>
    @endif

    @if(session('category_merge_undo'))
        <div class="flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-amber-200 bg-amber-50 px-5 py-3 text-xs text-amber-900">
            <span>{{ session('success') }}</span>
            <form action="{{ route('categories.bring-back', session('category_merge_undo')) }}#categories" method="POST">
                @csrf
                <button type="submit" class="rounded-xl bg-amber-600 hover:bg-amber-700 px-4 py-2 font-bold text-white cursor-pointer">Undo this merge</button>
            </form>
        </div>
    @endif

    <div class="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200 dark:border-slate-800 shadow-sm overflow-hidden">
        <div class="px-6 py-4 border-b border-slate-100 dark:border-slate-800 flex flex-wrap items-start justify-between gap-3">
            <div>
                <div class="flex items-center gap-2">
                    <h2 class="text-lg font-semibold text-slate-900 dark:text-white">Expense categories</h2>
                    <button type="button" data-open-rules class="inline-flex items-center gap-1.5 rounded-full border border-indigo-200 bg-indigo-50 px-2.5 py-1 text-[11px] font-bold text-indigo-700 hover:bg-indigo-100 cursor-pointer" title="Tips for a tidy category list">
                        <svg class="h-3.5 w-3.5" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" aria-hidden="true"><circle cx="10" cy="10" r="7.5"/><path d="M10 9.2v4.3M10 6.4v.1"/></svg>
                        Rules
                    </button>
                </div>
                <p class="text-sm text-slate-500 dark:text-slate-400 mt-1">Drag a category onto another to make it a subcategory or merge the two, or use the ⋯ menu. Categories that already have expenses cannot be deleted; archive them instead.</p>
            </div>
            <div class="inline-flex rounded-xl bg-slate-100 dark:bg-slate-800 p-1 gap-0.5" role="group" aria-label="Category kind">
                @foreach($kinds as $kind => $info)
                    <button type="button" data-kind-button="{{ $kind }}" aria-pressed="{{ $kind === 'expense' ? 'true' : 'false' }}"
                            class="rounded-lg px-4 py-1.5 text-xs font-bold text-slate-500 aria-pressed:bg-white aria-pressed:text-slate-900 aria-pressed:shadow cursor-pointer">{{ $info['label'] }}</button>
                @endforeach
            </div>
        </div>

        <div class="p-6 space-y-4">
            <div class="flex flex-wrap items-center gap-2">
                <input type="search" data-cat-search placeholder="Search categories and subcategories" class="flex-1 min-w-[180px] rounded-xl border border-slate-300 dark:border-slate-700 bg-slate-50 dark:bg-slate-800 px-3.5 py-2.5 text-xs text-slate-900 dark:text-white">
                <button type="button" data-new-category class="rounded-xl bg-indigo-600 hover:bg-indigo-700 px-5 py-2.5 text-xs font-bold text-white shadow-sm transition whitespace-nowrap cursor-pointer">+ New category</button>
            </div>

            @foreach($kinds as $kind => $info)
                @php $data = $managerData[$kind] @endphp
                <div data-kind-panel="{{ $kind }}" class="{{ $kind === 'expense' ? '' : 'hidden' }} space-y-3">
                    <p class="text-[11px] text-slate-500 dark:text-slate-400">
                        {{ $data['roots']->count() }} main · {{ $data['subCount'] }} sub · click a dot to change its colour · 🔒 cannot be moved
                    </p>

                    <div data-main-strip class="hidden fixed bottom-6 left-1/2 z-40 w-[min(420px,90vw)] -translate-x-1/2 rounded-xl border-2 border-dashed border-indigo-300 bg-indigo-50 px-4 py-4 shadow-xl text-center text-xs font-bold text-indigo-700">⬆ Drop here to make it a main category</div>

                    <div class="space-y-1.5" data-tree>
                        @forelse($data['roots'] as $root)
                            @php
                                $children = $data['childrenByParent'][$root->id] ?? collect();
                                $rootUsed = (int) ($root->{$info['countField']} ?? 0);
                                $totalUsed = $rootUsed + $children->sum(fn ($child) => (int) ($child->{$info['countField']} ?? 0));
                                $rootIsSub = $root->parent_id !== null;
                                $rootProtected = $categoryTree->isProtected($root);
                            @endphp
                            <div class="rounded-xl border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 transition" data-cat-group data-drop-main="{{ $root->id }}" data-locked="{{ $rootProtected ? 1 : 0 }}">
                                <div class="flex items-center gap-2 px-3 py-2 min-h-[44px]" data-cat="{{ json_encode([
                                    'id' => $root->id, 'type' => $kind, 'name' => $root->name, 'color' => $root->color ?? $info['dot'],
                                    'parent' => $root->parent_id, 'used' => $rootUsed, 'children' => (int) ($root->children_count ?? 0),
                                    'locked' => $rootProtected, 'canManage' => $canManageCategory($root, $kind), 'canMove' => $canMoveCategory($root),
                                    'canArchive' => $canArchiveCategory($root) && ! $rootProtected, 'archived' => false, 'link' => $root->color_link, 'activeChildren' => $children->count(),
                                ]) }}" @if($canMoveCategory($root)) draggable="true" @endif>
                                    <span class="hidden md:block w-4 text-center text-slate-300 select-none {{ $canMoveCategory($root) ? 'cursor-grab' : 'cursor-not-allowed' }}" title="{{ $canMoveCategory($root) ? 'Drag to move' : 'Cannot be moved' }}">{{ $canMoveCategory($root) ? '⋮⋮' : '🔒' }}</span>
                                    <button type="button" data-toggle-subs aria-label="Show subcategories of {{ $root->name }}" aria-expanded="false" class="w-6 h-6 rounded-md text-slate-500 hover:bg-slate-100 dark:hover:bg-slate-800 text-xs cursor-pointer {{ $children->isEmpty() ? 'invisible' : '' }}"><span data-chevron>▸</span></button>
                                    <button type="button" data-color-dot title="Change colour" class="p-1 rounded-full hover:bg-slate-100 dark:hover:bg-slate-800 cursor-pointer"><span class="block w-3.5 h-3.5 rounded-full" style="background-color: {{ $root->color ?? $info['dot'] }}"></span></button>
                                    <span class="font-bold text-xs text-slate-800 dark:text-slate-100 truncate" data-cat-name>{{ $root->name }}</span>
                                    @if($children->isNotEmpty())
                                        <span class="shrink-0 rounded-full bg-slate-100 dark:bg-slate-800 px-2 py-0.5 text-[10px] font-bold text-slate-500">{{ $children->count() }} sub</span>
                                    @endif
                                    @if($rootIsSub)
                                        <span class="shrink-0 text-[10px] text-amber-600" title="Its main category is archived">under {{ $data['names'][$root->parent_id] ?? 'archived' }}</span>
                                    @endif
                                    <span class="shrink-0 text-[10px] text-slate-400">{{ $totalUsed }} used{{ $children->isNotEmpty() ? ' (incl. subs)' : '' }}</span>
                                    <span class="flex-1"></span>
                                    @if($canManageCategory($root, $kind))
                                        @if(! $rootProtected && ! $rootIsSub)
                                            <button type="button" data-add-sub class="rounded-lg px-2 py-1 text-[11px] font-bold text-indigo-600 hover:bg-indigo-50 cursor-pointer" title="Add a subcategory under {{ $root->name }}">+ Sub</button>
                                        @endif
                                        <button type="button" data-open-menu aria-label="Actions for {{ $root->name }}" class="w-8 h-8 rounded-lg text-lg leading-none text-slate-500 hover:bg-slate-100 dark:hover:bg-slate-800 cursor-pointer">⋯</button>
                                    @else
                                        <span class="text-[10px] font-semibold text-slate-400">Shared</span>
                                    @endif
                                </div>

                                @if($children->isNotEmpty())
                                    <div class="hidden border-t border-slate-100 dark:border-slate-800 py-1" data-subs>
                                        @foreach($children as $child)
                                            @php
                                                $childUsed = (int) ($child->{$info['countField']} ?? 0);
                                                $childData = [
                                                    'id' => $child->id, 'type' => $kind, 'name' => $child->name, 'color' => $child->color ?? $info['dot'],
                                                    'parent' => $child->parent_id, 'used' => $childUsed, 'children' => 0, 'locked' => false,
                                                    'canManage' => $canManageCategory($child, $kind), 'canMove' => $canMoveCategory($child),
                                                    'canArchive' => $canArchiveCategory($child), 'archived' => false, 'link' => $child->color_link, 'index' => $children->pluck('id')->sort()->values()->search($child->id),
                                                ];
                                            @endphp
                                            <div class="flex items-center gap-2 pl-4 md:pl-10 pr-3 py-1.5 min-h-[38px]" data-cat="{{ json_encode($childData) }}" @if($canMoveCategory($child)) draggable="true" @endif>
                                                <span class="hidden md:block w-4 text-center text-slate-300 select-none cursor-grab">⋮⋮</span>
                                                <span class="text-slate-300">↳</span>
                                                <button type="button" data-color-dot title="Change colour" class="p-1 rounded-full hover:bg-slate-100 dark:hover:bg-slate-800 cursor-pointer"><span class="block w-3 h-3 rounded-full" style="background-color: {{ $child->color ?? $info['dot'] }}"></span></button>
                                                <span class="font-semibold text-xs text-slate-700 dark:text-slate-200 truncate" data-cat-name>{{ $child->name }}</span>
                                                <span class="shrink-0 text-[10px] text-slate-400">{{ $childUsed }} used</span>
                                                <span class="flex-1"></span>
                                                @if($canManageCategory($child, $kind))
                                                    <button type="button" data-open-menu aria-label="Actions for {{ $child->name }}" class="w-8 h-8 rounded-lg text-lg leading-none text-slate-500 hover:bg-slate-100 dark:hover:bg-slate-800 cursor-pointer">⋯</button>
                                                @else
                                                    <span class="text-[10px] font-semibold text-slate-400">Shared</span>
                                                @endif
                                            </div>
                                        @endforeach
                                        @if($canManageCategory($root, $kind) && ! $rootProtected)
                                            <div class="pl-4 md:pl-16 pr-3"><button type="button" data-add-sub data-parent-of="{{ $root->id }}" class="py-1.5 text-[11px] font-bold text-indigo-600 hover:underline cursor-pointer">+ Add subcategory</button></div>
                                        @endif
                                    </div>
                                @endif
                            </div>
                        @empty
                            <p class="text-xs text-slate-400 italic">No categories yet.</p>
                        @endforelse
                    </div>
                    <p data-no-match class="hidden text-xs text-slate-400 italic">No category matches.</p>

                    @if($data['archived']->isNotEmpty())
                        <details class="rounded-xl border border-slate-200 dark:border-slate-800 px-4 py-2">
                            <summary class="cursor-pointer text-xs font-bold text-slate-500">Archived ({{ $data['archived']->count() }})</summary>
                            <div class="mt-2 space-y-1">
                                @foreach($data['archived'] as $archivedCategory)
                                    <div class="flex items-center gap-2 py-1 text-xs opacity-80" data-cat="{{ json_encode(['id' => $archivedCategory->id, 'type' => $kind, 'name' => $archivedCategory->name, 'archived' => true]) }}">
                                        <span class="w-3 h-3 rounded-full shrink-0" style="background-color: {{ $archivedCategory->color ?? $info['dot'] }}"></span>
                                        <span class="font-semibold text-slate-700 dark:text-slate-200 truncate">{{ $archivedCategory->parent_id ? ($data['names'][$archivedCategory->parent_id] ?? '').' → ' : '' }}{{ $archivedCategory->name }}</span>
                                        <span class="flex-1"></span>
                                        @if($canArchiveCategory($archivedCategory))
                                            <button type="button" data-unarchive class="rounded-lg border border-slate-200 px-2.5 py-1 text-[11px] font-bold text-slate-600 hover:bg-slate-50 cursor-pointer">Unarchive</button>
                                        @else
                                            <span class="text-[10px] font-semibold text-slate-400">Shared</span>
                                        @endif
                                    </div>
                                @endforeach
                            </div>
                        </details>
                    @endif

                    @if($data['merged']->isNotEmpty())
                        <details class="rounded-xl border border-slate-200 dark:border-slate-800 px-4 py-2">
                            <summary class="cursor-pointer text-xs font-bold text-slate-500">Merged ({{ $data['merged']->count() }})</summary>
                            <div class="mt-2 space-y-1">
                                @foreach($data['merged'] as $mergedCategory)
                                    <div class="flex items-center gap-2 py-1 text-xs" data-merged="{{ $mergedCategory->id }}">
                                        <span class="w-3 h-3 rounded-full shrink-0" style="background-color: {{ $mergedCategory->color ?? $info['dot'] }}"></span>
                                        <span class="min-w-0 text-slate-700 dark:text-slate-200"><b>{{ $mergedCategory->name }}</b> <span class="text-slate-500">is now in {{ $mergedCategory->mergedInto?->label }}</span></span>
                                        <span class="flex-1"></span>
                                        @if($canArchiveCategory($mergedCategory))
                                            <form action="{{ route('categories.bring-back', ['type' => $kind, 'id' => $mergedCategory->id]) }}#categories" method="POST">
                                                @csrf
                                                <button type="submit" class="whitespace-nowrap rounded-lg border border-slate-200 px-2.5 py-1 text-[11px] font-bold text-slate-600 hover:bg-slate-50 cursor-pointer">Bring back</button>
                                            </form>
                                        @endif
                                    </div>
                                @endforeach
                            </div>
                        </details>
                    @endif
                </div>
            @endforeach
        </div>
    </div>

    {{-- Add / edit category dialog --}}
    <div id="cat-dialog" class="hidden fixed inset-0 z-50 bg-black/60 backdrop-blur-sm flex items-center justify-center p-4" data-dialog-scrim>
        <div class="bg-white dark:bg-slate-900 rounded-3xl p-6 max-w-md w-full max-h-[90vh] overflow-y-auto border border-slate-200 dark:border-slate-800 shadow-2xl" role="dialog" aria-modal="true" aria-labelledby="cat-dialog-title">
            <div class="flex items-center justify-between border-b border-slate-100 dark:border-slate-800 pb-3">
                <h3 id="cat-dialog-title" class="font-bold text-base text-slate-900 dark:text-white">New category</h3>
                <button type="button" data-dialog-close aria-label="Close" class="text-slate-400 hover:text-slate-600 text-xl font-bold cursor-pointer">&times;</button>
            </div>
            <form id="cat-dialog-form" method="POST" action="" class="space-y-4 pt-4">
                @csrf
                <input type="hidden" name="_method" value="PUT" disabled>
                <input type="hidden" name="_dialog" value="create">
                <input type="hidden" name="_type" value="expense">
                <input type="hidden" name="_id" value="">
                <input type="hidden" name="color" value="#6366f1">
                <input type="hidden" name="color_link" value="" disabled>
                <input type="hidden" name="add_another" value="" disabled>

                <div>
                    <label for="cat-dialog-name" class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">Name</label>
                    <input type="text" id="cat-dialog-name" name="name" required maxlength="80" autocomplete="off" class="w-full rounded-xl border border-slate-300 dark:border-slate-700 bg-slate-50 dark:bg-slate-800 px-3.5 py-2.5 text-xs text-slate-900 dark:text-white">
                    <p data-dialog-error class="hidden mt-1 text-xs font-semibold text-rose-600"></p>
                </div>

                <div data-where-block>
                    <span class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">Where</span>
                    <div class="inline-flex rounded-xl bg-slate-100 dark:bg-slate-800 p-1 gap-0.5" role="group">
                        <button type="button" data-where="main" aria-pressed="true" class="rounded-lg px-3 py-1.5 text-xs font-bold text-slate-500 aria-pressed:bg-white aria-pressed:text-slate-900 aria-pressed:shadow cursor-pointer">Main category</button>
                        <button type="button" data-where="sub" aria-pressed="false" class="rounded-lg px-3 py-1.5 text-xs font-bold text-slate-500 aria-pressed:bg-white aria-pressed:text-slate-900 aria-pressed:shadow cursor-pointer">Under a category</button>
                    </div>
                    <select name="parent_id" id="cat-dialog-parent" class="hidden mt-2 w-full rounded-xl border border-slate-300 dark:border-slate-700 bg-slate-50 dark:bg-slate-800 px-3.5 py-2.5 text-xs text-slate-900 dark:text-white"></select>
                </div>
                <p data-edit-parent-note class="hidden text-[11px] text-slate-500">To change where it sits, use ⋯ → Move under…</p>

                <div>
                    <span class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-2">Colour</span>
                    <div data-link-buttons class="hidden mb-2 flex-wrap gap-2">
                        <button type="button" data-link="shade" aria-pressed="false" class="inline-flex items-center gap-2 rounded-full border border-slate-300 px-3 py-1 text-xs font-semibold text-slate-700 aria-pressed:border-slate-900 aria-pressed:ring-1 aria-pressed:ring-slate-900 cursor-pointer"><span data-shade-dot class="inline-block w-4 h-4 rounded-full"></span><span data-shade-label></span></button>
                        <button type="button" data-link="same" aria-pressed="false" class="inline-flex items-center gap-2 rounded-full border border-slate-300 px-3 py-1 text-xs font-semibold text-slate-700 aria-pressed:border-slate-900 aria-pressed:ring-1 aria-pressed:ring-slate-900 cursor-pointer"><span data-same-dot class="inline-block w-4 h-4 rounded-full"></span><span data-same-label></span></button>
                    </div>
                    <div class="cat-swatches" data-swatches></div>
                    <div class="mt-3 flex items-center gap-2">
                        <span class="text-[11px] text-slate-500">Custom</span>
                        <input type="color" data-color-picker value="#6366f1" class="h-9 w-10 rounded-lg border border-slate-300 bg-white p-0.5 cursor-pointer">
                        <input type="text" data-color-hex maxlength="7" placeholder="#6366f1" class="w-28 rounded-lg border border-slate-300 dark:border-slate-700 bg-slate-50 dark:bg-slate-800 px-2.5 py-2 font-mono text-xs text-slate-900 dark:text-white">
                    </div>
                </div>

                <div>
                    <span class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">Shows as</span>
                    <div data-dialog-preview class="flex items-center gap-2 rounded-xl border border-dashed border-slate-300 bg-slate-50 dark:bg-slate-800 px-3 py-2.5 text-xs font-bold text-slate-800 dark:text-slate-100"></div>
                </div>

                <div class="flex flex-wrap items-center justify-end gap-2 pt-3 border-t border-slate-100 dark:border-slate-800">
                    <button type="button" data-dialog-close class="px-4 py-2 rounded-xl text-xs font-semibold text-slate-500 hover:bg-slate-100 cursor-pointer">Cancel</button>
                    <button type="button" data-save-another class="px-4 py-2 rounded-xl border border-slate-300 text-xs font-bold text-slate-700 hover:bg-slate-50 cursor-pointer">Save &amp; add another</button>
                    <button type="submit" data-save class="px-5 py-2.5 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-bold shadow-sm transition cursor-pointer">Add</button>
                </div>
            </form>
        </div>
    </div>

    {{-- Move category dialog (preview and warning come from categories.move.preview) --}}
    <div id="move-cat-modal" class="hidden fixed inset-0 z-50 bg-black/60 backdrop-blur-sm flex items-center justify-center p-4" onclick="if(event.target === this) closeMoveCategoryModal()">
        <div class="bg-white dark:bg-slate-900 rounded-3xl p-6 max-w-md w-full border border-slate-200 dark:border-slate-800 shadow-2xl space-y-4" onclick="event.stopPropagation()">
            <div class="flex items-center justify-between border-b border-slate-100 dark:border-slate-800 pb-3">
                <h3 class="font-bold text-base text-slate-900 dark:text-white">Move <span id="move-cat-name"></span></h3>
                <button type="button" onclick="closeMoveCategoryModal()" class="text-slate-400 hover:text-slate-600 text-xl font-bold cursor-pointer">&times;</button>
            </div>
            <form id="move-cat-form" action="" method="POST" class="space-y-4">
                @csrf
                <div>
                    <label for="move-cat-parent" class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">Move to</label>
                    <select name="parent_id" id="move-cat-parent" onchange="previewCategoryMove()" class="w-full rounded-xl border border-slate-300 dark:border-slate-700 bg-slate-50 dark:bg-slate-800 px-3.5 py-2.5 text-xs text-slate-900 dark:text-white"></select>
                </div>
                <div id="move-cat-preview" class="hidden rounded-2xl border px-4 py-3 text-xs leading-relaxed"></div>
                <div class="flex items-center justify-end gap-2 pt-2 border-t border-slate-100 dark:border-slate-800">
                    <button type="button" onclick="closeMoveCategoryModal()" class="px-4 py-2 rounded-xl text-xs font-semibold text-slate-500 hover:bg-slate-100 cursor-pointer">Cancel</button>
                    <button type="submit" id="move-cat-confirm" disabled class="px-5 py-2.5 rounded-xl bg-amber-600 hover:bg-amber-700 disabled:opacity-40 disabled:cursor-not-allowed text-white text-xs font-bold shadow-sm transition cursor-pointer">Confirm move</button>
                </div>
            </form>
        </div>
    </div>

    {{-- Merge dialog (what it affects comes from categories.merge.preview) --}}
    <div id="merge-cat-modal" style="margin: 0" class="hidden fixed inset-0 z-50 bg-black/60 backdrop-blur-sm flex items-center justify-center p-4">
        <div class="bg-white dark:bg-slate-900 rounded-3xl p-6 max-w-md w-full max-h-[90vh] overflow-y-auto border border-slate-200 dark:border-slate-800 shadow-2xl space-y-4" role="dialog" aria-modal="true" aria-labelledby="merge-cat-title">
            <div class="flex items-center justify-between border-b border-slate-100 dark:border-slate-800 pb-3">
                <h3 id="merge-cat-title" class="font-bold text-base text-slate-900 dark:text-white">Merge <span id="merge-cat-name"></span></h3>
                <button type="button" data-merge-close aria-label="Close" class="text-slate-400 hover:text-slate-600 text-xl font-bold cursor-pointer">&times;</button>
            </div>
            <form id="merge-cat-form" action="" method="POST" class="space-y-4">
                @csrf
                <div>
                    <label for="merge-cat-target" class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">Merge into</label>
                    <select name="target_id" id="merge-cat-target" required class="w-full rounded-xl border border-slate-300 dark:border-slate-700 bg-slate-50 dark:bg-slate-800 px-3.5 py-2.5 text-xs text-slate-900 dark:text-white"></select>
                </div>
                <div id="merge-cat-rename" class="hidden">
                    <label for="merge-cat-new-name" class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">Name after merging</label>
                    <input type="text" name="name" id="merge-cat-new-name" required maxlength="80" autocomplete="off" class="w-full rounded-xl border border-slate-300 dark:border-slate-700 bg-slate-50 dark:bg-slate-800 px-3.5 py-2.5 text-xs text-slate-900 dark:text-white">
                    <div id="merge-cat-name-picks" class="mt-2 flex flex-wrap gap-2"></div>
                </div>
                <div id="merge-cat-preview" class="hidden"></div>
                <div class="flex items-center justify-end gap-2 pt-2 border-t border-slate-100 dark:border-slate-800">
                    <button type="button" data-merge-close class="px-4 py-2 rounded-xl text-xs font-semibold text-slate-500 hover:bg-slate-100 cursor-pointer">Cancel</button>
                    <button type="submit" id="merge-cat-confirm" disabled class="px-5 py-2.5 rounded-xl bg-amber-600 hover:bg-amber-700 disabled:opacity-40 disabled:cursor-not-allowed text-white text-xs font-bold shadow-sm transition cursor-pointer">Merge</button>
                </div>
            </form>
        </div>
    </div>

    @include('settings._category_rules')
</div>

<script>
    const categoryManagerConfig = @js([
        'palette' => ['#ef4444', '#f97316', '#f59e0b', '#eab308', '#84cc16', '#22c55e', '#10b981', '#14b8a6', '#06b6d4', '#0ea5e9', '#3b82f6', '#6366f1', '#8b5cf6', '#a855f7', '#ec4899', '#64748b'],
        'token' => csrf_token(),
        'defaults' => ['expense' => '#6366f1', 'personal' => '#ec4899'],
        'mainChoices' => ['expense' => $managerData['expense']['mainChoices'], 'personal' => $managerData['personal']['mainChoices']],
        'mergeChoices' => ['expense' => $managerData['expense']['mergeChoices'], 'personal' => $managerData['personal']['mergeChoices']],
        'urls' => [
            'store' => ['expense' => route('categories.expense.store'), 'personal' => route('categories.personal.store')],
            'update' => ['expense' => route('categories.expense.update', '__ID__'), 'personal' => route('categories.personal.update', '__ID__')],
            'destroy' => ['expense' => route('categories.expense.destroy', '__ID__'), 'personal' => route('categories.personal.destroy', '__ID__')],
            'archive' => route('categories.archive', ['type' => '__TYPE__', 'id' => '__ID__']),
            'move' => route('categories.move', ['type' => '__TYPE__', 'id' => '__ID__']),
            'preview' => route('categories.move.preview', ['type' => '__TYPE__', 'id' => '__ID__']),
            'merge' => route('categories.merge', ['type' => '__TYPE__', 'id' => '__ID__']),
            'mergePreview' => route('categories.merge.preview', ['type' => '__TYPE__', 'id' => '__ID__']),
        ],
        'reopen' => $reopenDialog,
    ]);
    const categoryMainChoices = categoryManagerConfig.mainChoices;
    let categoryMoveState = null;

    function categoryUrl(template, type, id) {
        return template.replace('__TYPE__', type).replace('__ID__', id);
    }

    function openMoveCategoryModal(type, id, name, parentId, childCount, preselect) {
        categoryMoveState = { type, id, parentId };
        document.getElementById('move-cat-name').textContent = name;
        document.getElementById('move-cat-form').action = categoryUrl(categoryManagerConfig.urls.move, type, id) + '#categories';

        const select = document.getElementById('move-cat-parent');
        select.innerHTML = '';
        select.add(new Option('— Choose where to move it —', '__none'));
        if (parentId !== null) {
            select.add(new Option('Make it a main category', ''));
        }
        categoryMainChoices[type]
            .filter((choice) => choice.id !== id && choice.id !== parentId)
            .forEach((choice) => select.add(new Option('Under ' + choice.name + (childCount > 0 ? ' (its ' + childCount + ' subcategories come along)' : ''), choice.id)));

        document.getElementById('move-cat-preview').classList.add('hidden');
        document.getElementById('move-cat-confirm').disabled = true;
        document.getElementById('move-cat-modal').classList.remove('hidden');

        if (preselect !== undefined && Array.from(select.options).some((option) => option.value === String(preselect))) {
            select.value = String(preselect);
            previewCategoryMove();
        }
    }

    function closeMoveCategoryModal() {
        document.getElementById('move-cat-modal').classList.add('hidden');
    }

    async function previewCategoryMove() {
        const select = document.getElementById('move-cat-parent');
        const box = document.getElementById('move-cat-preview');
        const confirmButton = document.getElementById('move-cat-confirm');
        confirmButton.disabled = true;
        if (select.value === '__none') {
            box.classList.add('hidden');
            return;
        }

        const { type, id } = categoryMoveState;
        const url = categoryUrl(categoryManagerConfig.urls.preview, type, id) + '?parent_id=' + encodeURIComponent(select.value);
        box.className = 'rounded-2xl border px-4 py-3 text-xs leading-relaxed border-slate-200 bg-slate-50 text-slate-600';
        box.textContent = 'Checking…';

        try {
            const response = await fetch(url, { headers: { 'Accept': 'application/json' } });
            const data = await response.json();
            if (!response.ok) {
                box.className = 'rounded-2xl border px-4 py-3 text-xs leading-relaxed border-rose-200 bg-rose-50 text-rose-700';
                box.textContent = data.error || data.message || 'This move is not allowed.';
                return;
            }

            const money = new Intl.NumberFormat('en-IN', { style: 'currency', currency: 'INR' }).format(data.expense_total);
            const parts = [
                '⚠ ' + data.category + ' has ' + data.expense_count + ' expense' + (data.expense_count === 1 ? '' : 's') + ' (' + money + ')'
                    + (data.subcategories.length ? ', subcategories ' + data.subcategories.join(', ') : '')
                    + ' and appears in ' + data.statement_count + ' saved statement' + (data.statement_count === 1 ? '' : 's') + '.',
                'After the move: ' + data.result + '.',
                data.new_parent
                    ? 'Totals, filters, statements and the tally will count it under ' + data.new_parent + '. Expenses keep their category; nothing is deleted.'
                    : 'It will be counted on its own again.',
                'Saved statements keep the same items and totals; only the names change. You can undo this.',
            ];
            box.className = 'rounded-2xl border px-4 py-3 text-xs leading-relaxed border-amber-200 bg-amber-50 text-amber-900 space-y-1';
            box.innerHTML = '';
            parts.forEach((text) => { const line = document.createElement('p'); line.textContent = text; box.append(line); });
            confirmButton.disabled = false;
        } catch (error) {
            box.className = 'rounded-2xl border px-4 py-3 text-xs leading-relaxed border-rose-200 bg-rose-50 text-rose-700';
            box.textContent = 'Could not check this move. Please try again.';
        }
    }

    (function () {
        const cfg = categoryManagerConfig;
        const root = document.querySelector('[data-cat-manager]');
        if (!root) { return; }
        const $ = (selector, scope = root) => scope.querySelector(selector);
        const $$ = (selector, scope = root) => Array.from(scope.querySelectorAll(selector));
        const catOf = (element) => JSON.parse(element.closest('[data-cat]').dataset.cat);

        /* ---- Normal | Personal switch ---- */
        function setKind(kind) {
            root.dataset.kind = kind;
            $$('[data-kind-panel]').forEach((panel) => panel.classList.toggle('hidden', panel.dataset.kindPanel !== kind));
            $$('[data-kind-button]').forEach((button) => button.setAttribute('aria-pressed', button.dataset.kindButton === kind ? 'true' : 'false'));
            try { sessionStorage.setItem('catKind', kind); } catch (e) { /* storage unavailable */ }
            closeFloating();
            applySearch();
        }
        $$('[data-kind-button]').forEach((button) => button.addEventListener('click', () => setKind(button.dataset.kindButton)));

        /* ---- expand / collapse (remembered while the tab is open) ---- */
        const openKey = (cat) => cat.type + ':' + cat.id;
        let openGroups = new Set();
        try { openGroups = new Set(JSON.parse(sessionStorage.getItem('catOpen') || '[]')); } catch (e) { /* ignore */ }
        function paintGroup(group) {
            const subs = $('[data-subs]', group);
            if (!subs) { return; }
            const cat = JSON.parse($('[data-cat]', group).dataset.cat);
            const open = openGroups.has(openKey(cat));
            subs.classList.toggle('hidden', !open);
            const toggle = $('[data-toggle-subs]', group);
            toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
            $('[data-chevron]', toggle).textContent = open ? '▾' : '▸';
        }
        function toggleGroup(group, force) {
            const cat = JSON.parse($('[data-cat]', group).dataset.cat);
            const key = openKey(cat);
            const open = force === undefined ? !openGroups.has(key) : force;
            open ? openGroups.add(key) : openGroups.delete(key);
            try { sessionStorage.setItem('catOpen', JSON.stringify([...openGroups])); } catch (e) { /* ignore */ }
            paintGroup(group);
        }
        $$('[data-cat-group]').forEach(paintGroup);

        /* ---- search ---- */
        const searchInput = $('[data-cat-search]');
        function applySearch() {
            const query = searchInput.value.trim().toLowerCase();
            const panel = $('[data-kind-panel]:not(.hidden)');
            let shown = 0;
            $$('[data-cat-group]', panel).forEach((group) => {
                const rows = $$('[data-cat]', group);
                const mainMatch = !query || rows[0].querySelector('[data-cat-name]').textContent.toLowerCase().includes(query);
                const subMatch = rows.slice(1).some((row) => row.querySelector('[data-cat-name]').textContent.toLowerCase().includes(query));
                group.classList.toggle('hidden', !(mainMatch || subMatch));
                if (query && subMatch) { const subs = $('[data-subs]', group); if (subs) { subs.classList.remove('hidden'); } }
                else { paintGroup(group); }
                if (mainMatch || subMatch) { shown++; }
            });
            $('[data-no-match]', panel).classList.toggle('hidden', shown > 0 || $$('[data-cat-group]', panel).length === 0);
        }
        searchInput.addEventListener('input', applySearch);

        /* ---- posting actions (archive, delete, quick colour) ---- */
        function postForm(url, method, fields) {
            const form = document.createElement('form');
            form.method = 'POST';
            form.action = url + '#categories';
            const add = (name, value) => { const input = document.createElement('input'); input.type = 'hidden'; input.name = name; input.value = value; form.append(input); };
            add('_token', cfg.token);
            if (method !== 'POST') { add('_method', method); }
            Object.entries(fields || {}).forEach(([name, value]) => add(name, value));
            document.body.append(form);
            form.submit();
        }

        /* ---- floating menu / colour pop-up ---- */
        let floating = null;
        function closeFloating() { if (floating) { floating.remove(); floating = null; } }
        function placeFloating(element, anchor) {
            document.body.append(element);
            const rect = anchor.getBoundingClientRect();
            element.style.top = Math.max(8, Math.min(rect.bottom + 4, window.innerHeight - element.offsetHeight - 8)) + 'px';
            element.style.left = Math.max(8, Math.min(rect.left, window.innerWidth - element.offsetWidth - 8)) + 'px';
            floating = element;
        }
        function floatingBox(extraClass) {
            const box = document.createElement('div');
            box.className = 'fixed z-[60] rounded-xl border border-slate-200 bg-white p-1.5 shadow-xl ' + (extraClass || 'min-w-[220px]');
            box.addEventListener('click', (event) => event.stopPropagation());
            return box;
        }
        document.addEventListener('click', closeFloating);
        document.addEventListener('keydown', (event) => { if (event.key === 'Escape') { closeFloating(); closeDialog(); closeMoveCategoryModal(); closeMerge(); closeRules(); } });

        function menuItem(box, label, options = {}) {
            const button = document.createElement('button');
            button.type = 'button';
            button.className = 'flex w-full items-center gap-2 rounded-lg px-2.5 py-2 text-left text-xs font-semibold ' + (options.danger ? 'text-rose-600 ' : 'text-slate-700 ') + (options.disabled ? 'opacity-40 cursor-not-allowed' : 'hover:bg-slate-100 cursor-pointer');
            button.textContent = label;
            if (options.disabled) {
                button.disabled = true;
                if (options.why) { const why = document.createElement('span'); why.className = 'ml-auto text-[10px] font-medium text-slate-400'; why.textContent = options.why; button.append(why); }
            } else {
                button.addEventListener('click', () => { closeFloating(); options.onClick(); });
            }
            box.append(button);
        }

        function openMenu(anchor) {
            closeFloating();
            const cat = catOf(anchor);
            const isSub = cat.parent !== null;
            const box = floatingBox();
            menuItem(box, '✏️ Edit name & colour', { onClick: () => openDialog({ type: cat.type, edit: cat }) });
            if (!isSub && !cat.locked) { menuItem(box, '➕ Add subcategory', { onClick: () => openDialog({ type: cat.type, parent: cat.id }) }); }
            menuItem(box, '↪ Move under…', { disabled: !cat.canMove, why: cat.locked ? 'protected' : 'not yours', onClick: () => openMoveCategoryModal(cat.type, cat.id, cat.name, cat.parent, cat.children) });
            if (isSub) { menuItem(box, '⬆ Make main category', { disabled: !cat.canMove, why: 'not yours', onClick: () => openMoveCategoryModal(cat.type, cat.id, cat.name, cat.parent, cat.children, '') }); }
            menuItem(box, '⇄ Merge into…', { disabled: !cat.canMove, why: cat.locked ? 'protected' : 'not yours', onClick: () => openMerge(cat) });
            box.append(Object.assign(document.createElement('hr'), { className: 'my-1 border-slate-100' }));
            menuItem(box, '🗄 Archive', { disabled: !cat.canArchive, why: cat.locked ? 'protected' : 'not yours', onClick: () => { if (cat.activeChildren > 0 && !confirm('Archive "' + cat.name + '"? Its ' + cat.activeChildren + ' subcategor' + (cat.activeChildren === 1 ? 'y' : 'ies') + ' will be archived too, because a subcategory cannot stay active under an archived category. Expenses are not changed.')) { return; } postForm(categoryUrl(cfg.urls.archive, cat.type, cat.id), 'POST'); } });
            const deleteWhy = cat.used > 0 ? cat.used + ' expense' + (cat.used === 1 ? '' : 's') : (cat.children > 0 ? 'has subcategories' : '');
            menuItem(box, '🗑 Delete', { danger: true, disabled: deleteWhy !== '', why: deleteWhy, onClick: () => { if (confirm('Delete "' + cat.name + '"?')) { postForm(categoryUrl(cfg.urls.destroy[cat.type], cat.type, cat.id).replace('__ID__', cat.id), 'DELETE'); } } });
            placeFloating(box, anchor);
        }

        function openColorPop(anchor) {
            closeFloating();
            const cat = catOf(anchor);
            if (!cat.canManage) { return; }
            const parentColor = cat.parent !== null ? parentColorOf(anchor) : null;
            const box = floatingBox('p-3');
            const title = document.createElement('p');
            title.className = 'mb-2 text-xs font-bold text-slate-800';
            title.textContent = cat.name + ' colour';
            box.append(title);
            if (parentColor) {
                const row = document.createElement('div');
                row.className = 'mb-2 flex flex-wrap gap-2';
                [['shade', 'Shade of ' + parentColor.name, shadeOf(parentColor.color, cat.index || 0)], ['same', 'Same as ' + parentColor.name, parentColor.color]].forEach(([link, label, color]) => {
                    const button = document.createElement('button');
                    button.type = 'button';
                    button.className = 'inline-flex items-center gap-2 rounded-full border border-slate-300 px-3 py-1 text-xs font-semibold text-slate-700 cursor-pointer' + (cat.link === link ? ' border-slate-900 ring-1 ring-slate-900' : '');
                    button.innerHTML = '<span class="inline-block w-4 h-4 rounded-full"></span><span></span>';
                    button.firstChild.style.backgroundColor = color;
                    button.lastChild.textContent = label;
                    button.addEventListener('click', () => postForm(categoryUrl(cfg.urls.update[cat.type], cat.type, cat.id).replace('__ID__', cat.id), 'PUT', { name: cat.name, color_link: link }));
                    row.append(button);
                });
                box.append(row);
            }
            const grid = document.createElement('div');
            grid.className = 'cat-swatches';
            cfg.palette.forEach((color) => {
                const swatch = document.createElement('button');
                swatch.type = 'button';
                swatch.className = 'cat-swatch';
                swatch.style.backgroundColor = color;
                swatch.title = color;
                swatch.setAttribute('aria-pressed', color.toLowerCase() === String(cat.color).toLowerCase() ? 'true' : 'false');
                swatch.addEventListener('click', () => postForm(categoryUrl(cfg.urls.update[cat.type], cat.type, cat.id).replace('__ID__', cat.id), 'PUT', { name: cat.name, color }));
                grid.append(swatch);
            });
            box.append(grid);
            const custom = document.createElement('button');
            custom.type = 'button';
            custom.className = 'mt-2 text-xs font-bold text-indigo-600 hover:underline cursor-pointer';
            custom.textContent = 'Custom colour…';
            custom.addEventListener('click', () => { closeFloating(); openDialog({ type: cat.type, edit: cat }); });
            box.append(custom);
            placeFloating(box, anchor);
        }
        function parentColorOf(element) {
            const group = element.closest('[data-cat-group]');
            const main = JSON.parse($('[data-cat]', group).dataset.cat);
            return { name: main.name, color: main.color };
        }

        /* ---- colour of the nth subcategory: same recipe as CategoryTreeService::shade ---- */
        function shadeOf(hex, index) {
            const steps = [[255, 0.30], [0, 0.22], [255, 0.55], [0, 0.40], [255, 0.72], [0, 0.55]];
            const [target, amount] = steps[index % steps.length];
            const channels = hex.replace('#', '').match(/.{2}/g).map((channel) => parseInt(channel, 16));
            return '#' + channels.map((value) => Math.round(value + (target - value) * amount).toString(16).padStart(2, '0')).join('');
        }

        /* ---- add / edit dialog ---- */
        const dialog = $('#cat-dialog');
        const form = $('#cat-dialog-form');
        const field = (name) => form.elements[name];
        const state = { mode: 'create', type: 'expense', parent: null, link: null, index: 0, color: '#6366f1' };

        function mainsFor(type) { return cfg.mainChoices[type]; }
        function parentChoice() { return state.parent === null ? null : mainsFor(state.type).find((main) => String(main.id) === String(state.parent)) || null; }
        function linkColor(link, parent) { return link === 'same' ? parent.color : shadeOf(parent.color, state.index); }
        function effectiveColor() { const parent = parentChoice(); return state.link && parent ? linkColor(state.link, parent) : state.color; }

        function paintDialog() {
            const parent = parentChoice();
            if (!parent) { state.link = null; }
            if (parent && state.mode === 'create') { state.index = parent.siblings; }
            const color = effectiveColor();
            field('color').value = color;
            field('color_link').value = state.link || '';
            field('color_link').disabled = !state.link;
            $('[data-color-picker]').value = color;
            if (document.activeElement !== $('[data-color-hex]')) { $('[data-color-hex]').value = state.link ? '' : color; }

            const linkBox = $('[data-link-buttons]');
            linkBox.classList.toggle('hidden', !parent);
            linkBox.classList.toggle('flex', !!parent);
            $$('[data-link]', linkBox).forEach((button) => button.setAttribute('aria-pressed', state.link === button.dataset.link ? 'true' : 'false'));
            if (parent) {
                $('[data-shade-dot]').style.backgroundColor = linkColor('shade', parent);
                $('[data-shade-label]').textContent = 'Shade of ' + parent.name;
                $('[data-same-dot]').style.backgroundColor = parent.color;
                $('[data-same-label]').textContent = 'Same as ' + parent.name;
            }

            const grid = $('[data-swatches]');
            grid.innerHTML = '';
            cfg.palette.forEach((swatchColor) => {
                const swatch = document.createElement('button');
                swatch.type = 'button';
                swatch.className = 'cat-swatch';
                swatch.style.backgroundColor = swatchColor;
                swatch.title = swatchColor;
                swatch.setAttribute('aria-pressed', !state.link && swatchColor.toLowerCase() === color.toLowerCase() ? 'true' : 'false');
                swatch.addEventListener('click', () => { state.link = null; state.color = swatchColor; paintDialog(); });
                grid.append(swatch);
            });

            const name = field('name').value.trim() || (parent ? 'Subcategory' : 'Category');
            const preview = $('[data-dialog-preview]');
            preview.innerHTML = '';
            const dot = document.createElement('span');
            dot.className = 'inline-block w-3.5 h-3.5 rounded-full shrink-0';
            dot.style.backgroundColor = color;
            preview.append(dot);
            if (parent) { const parentLabel = document.createElement('span'); parentLabel.className = 'text-slate-500 font-semibold'; parentLabel.textContent = parent.name + ' →'; preview.append(parentLabel); }
            preview.append(document.createTextNode(name));
        }

        function setWhere(sub) {
            $$('[data-where]', dialog).forEach((button) => button.setAttribute('aria-pressed', (button.dataset.where === 'sub') === sub ? 'true' : 'false'));
            const select = field('parent_id');
            select.classList.toggle('hidden', !sub);
            if (!sub) {
                state.parent = null;
                select.value = '';
            } else if (!select.value && select.options.length) {
                select.selectedIndex = 0;
                state.parent = select.value;
            }
            if (sub && !state.parent) { state.parent = select.value || null; }
            if (sub && state.parent && state.mode === 'create' && !state.touchedColor) { state.link = 'shade'; }
            paintDialog();
        }

        function showError(message) {
            const element = $('[data-dialog-error]');
            element.textContent = message || '';
            element.classList.toggle('hidden', !message);
        }

        function openDialog({ type, parent = null, edit = null, reopen = null }) {
            closeFloating();
            state.mode = edit || (reopen && reopen.mode !== 'create') ? 'edit' : 'create';
            state.type = type;
            state.touchedColor = !!(reopen && reopen.color && !reopen.link);
            const editing = edit || (reopen && reopen.mode !== 'create' ? { id: reopen.id, parent: null } : null);

            field('_dialog').value = state.mode;
            field('_type').value = type;
            field('_id').value = editing ? editing.id : '';
            field('_method').disabled = state.mode !== 'edit';
            field('add_another').value = '';
            field('add_another').disabled = true;
            form.action = (state.mode === 'edit'
                ? cfg.urls.update[type].replace('__ID__', editing.id)
                : cfg.urls.store[type]) + '#categories';

            const select = field('parent_id');
            select.innerHTML = '';
            mainsFor(type).filter((main) => !editing || String(main.id) !== String(editing.id)).forEach((main) => select.add(new Option(main.name, main.id)));

            const title = $('#cat-dialog-title');
            if (state.mode === 'edit') {
                const cat = edit || { name: reopen.name, color: reopen.color, parent: null };
                title.textContent = 'Edit ' + (cat.name || 'category');
                field('name').value = reopen ? (reopen.name || '') : cat.name;
                state.color = reopen ? (reopen.color || cfg.defaults[type]) : (cat.color || cfg.defaults[type]);
                state.link = reopen ? (reopen.link || null) : (edit.link || null);
                state.index = edit && edit.index !== undefined ? edit.index : 0;
                state.parent = edit ? (edit.parent !== null ? String(edit.parent) : null) : null;
                $('[data-where-block]').classList.add('hidden');
                const note = $('[data-edit-parent-note]');
                note.classList.toggle('hidden', state.parent === null);
                // Subcategory being edited: its main category is needed to offer "Shade of" / "Same as".
                if (state.parent !== null && !mainsFor(type).some((main) => String(main.id) === state.parent)) { state.parent = null; }
                select.disabled = true;
                field('parent_id').value = state.parent || '';
                $('[data-save]').textContent = 'Save';
                $('[data-save-another]').classList.add('hidden');
            } else {
                title.textContent = parent !== null ? 'New subcategory' : 'New category';
                field('name').value = reopen ? (reopen.name || '') : '';
                state.color = reopen && reopen.color ? reopen.color : cfg.defaults[type];
                state.link = reopen ? (reopen.link || null) : (parent !== null ? 'shade' : null);
                state.parent = parent !== null ? String(parent) : null;
                $('[data-where-block]').classList.remove('hidden');
                $('[data-edit-parent-note]').classList.add('hidden');
                select.disabled = false;
                $('[data-save]').textContent = 'Add';
                $('[data-save-another]').classList.remove('hidden');
                if (state.parent !== null) { select.value = state.parent; }
                setWhere(state.parent !== null);
            }
            showError(reopen ? reopen.error : '');
            paintDialog();
            dialog.classList.remove('hidden');
            setTimeout(() => field('name').focus(), 20);
        }
        function closeDialog() { dialog.classList.add('hidden'); }

        $$('[data-dialog-close]', dialog).forEach((button) => button.addEventListener('click', closeDialog));
        dialog.addEventListener('click', (event) => { if (event.target === dialog) { closeDialog(); } });
        $$('[data-where]', dialog).forEach((button) => button.addEventListener('click', () => setWhere(button.dataset.where === 'sub')));
        field('parent_id').addEventListener('change', () => { state.parent = field('parent_id').value || null; if (!state.touchedColor) { state.link = state.parent !== null ? 'shade' : null; } paintDialog(); });
        $$('[data-link]', dialog).forEach((button) => button.addEventListener('click', () => { state.link = button.dataset.link; state.touchedColor = true; paintDialog(); }));
        $('[data-color-picker]').addEventListener('input', (event) => { state.touchedColor = true; state.link = null; state.color = event.target.value; paintDialog(); });
        $('[data-color-hex]').addEventListener('input', (event) => {
            const value = event.target.value.trim();
            if (/^#[0-9a-f]{6}$/i.test(value)) { state.touchedColor = true; state.link = null; state.color = value; paintDialog(); }
        });
        field('name').addEventListener('input', () => { showError(''); paintDialog(); });
        field('name').addEventListener('keydown', (event) => {
            if (event.key === 'Enter') {
                event.preventDefault();
                (event.ctrlKey || event.shiftKey) && state.mode === 'create' ? submitAnother() : form.requestSubmit($('[data-save]'));
            }
        });
        function submitAnother() {
            field('add_another').disabled = false;
            field('add_another').value = '1';
            form.requestSubmit($('[data-save]'));
        }
        $('[data-save-another]').addEventListener('click', submitAnother);
        form.addEventListener('submit', (event) => {
            const sub = state.mode === 'create' && $('[data-where][aria-pressed="true"]').dataset.where === 'sub';
            if (!field('name').value.trim()) { event.preventDefault(); showError('Type a name.'); return; }
            if (sub && !field('parent_id').value) { event.preventDefault(); showError('Pick its main category.'); return; }
            if (state.mode === 'create' && !sub) { field('parent_id').disabled = true; }
            if (state.mode === 'edit') { field('parent_id').disabled = true; }
        });

        /* ---- merge dialog ---- */
        const mergeModal = $('#merge-cat-modal');
        const mergeTarget = $('#merge-cat-target');
        const mergeBox = $('#merge-cat-preview');
        const mergeConfirm = $('#merge-cat-confirm');
        const mergeName = $('#merge-cat-new-name');
        let merging = null;
        let mergeCheck = 0;

        function openMerge(cat, preselect) {
            merging = cat;
            $('#merge-cat-name').textContent = cat.name;
            $('#merge-cat-form').action = categoryUrl(cfg.urls.merge, cat.type, cat.id) + '#categories';
            mergeTarget.innerHTML = '';
            mergeTarget.add(new Option('— Choose a category —', ''));
            cfg.mergeChoices[cat.type]
                .filter((choice) => choice.id !== cat.id && choice.parent !== cat.id)
                .forEach((choice) => mergeTarget.add(new Option(choice.label, choice.id)));
            mergeTarget.value = preselect === undefined ? '' : String(preselect);
            checkMerge();
            mergeModal.classList.remove('hidden');
        }
        function closeMerge() { mergeModal.classList.add('hidden'); }
        function paintMergeBox(colour, lines) {
            mergeBox.className = 'rounded-2xl border px-4 py-3 text-xs leading-relaxed space-y-1 ' + colour;
            mergeBox.replaceChildren(...lines.map((text) => Object.assign(document.createElement('p'), { textContent: text })));
        }
        async function checkMerge() {
            const check = ++mergeCheck;
            mergeConfirm.disabled = true;
            const choice = cfg.mergeChoices[merging.type].find((item) => String(item.id) === mergeTarget.value);
            $('#merge-cat-rename').classList.toggle('hidden', !choice);
            mergeBox.className = 'hidden';
            if (!choice) { return; }

            mergeName.value = choice.name;
            $('#merge-cat-name-picks').replaceChildren(...[...new Set([choice.name, merging.name])].map((name) => {
                const pick = Object.assign(document.createElement('button'), { type: 'button', textContent: name, className: 'rounded-full border border-slate-300 px-3 py-1 text-xs font-semibold text-slate-700 hover:bg-slate-50 cursor-pointer' });
                pick.addEventListener('click', () => { mergeName.value = name; });
                return pick;
            }));
            paintMergeBox('border-slate-200 bg-slate-50 text-slate-600', ['Checking…']);

            try {
                const response = await fetch(categoryUrl(cfg.urls.mergePreview, merging.type, merging.id) + '?target_id=' + encodeURIComponent(choice.id), { headers: { 'Accept': 'application/json' } });
                const data = await response.json();
                if (check !== mergeCheck) { return; }
                if (!response.ok) { paintMergeBox('border-rose-200 bg-rose-50 text-rose-700', [data.error || data.message || 'This merge is not allowed.']); return; }
                const money = new Intl.NumberFormat('en-IN', { style: 'currency', currency: 'INR' }).format(data.expense_total);
                paintMergeBox('border-amber-200 bg-amber-50 text-amber-900', [
                    data.expense_count + ' expense' + (data.expense_count === 1 ? '' : 's') + ' (' + money + ') will move from ' + data.category + ' to ' + data.target + '.',
                    ...(data.subcategories.length ? ['Its subcategories (' + data.subcategories.join(', ') + ') will sit under ' + data.new_parent + '.'] : []),
                    ...(data.fuel_warning ? ['⚠ The expense form offers the petrol log only for categories called Petrol, Fuel or Diesel. Use Move under… instead to keep it.'] : []),
                    merging.name + ' leaves the tabs and lists. Amounts do not change, and you can bring it back from the Merged list.',
                ]);
                mergeConfirm.disabled = false;
            } catch (error) {
                if (check === mergeCheck) { paintMergeBox('border-rose-200 bg-rose-50 text-rose-700', ['Could not check this merge. Please try again.']); }
            }
        }
        mergeTarget.addEventListener('change', checkMerge);
        mergeModal.addEventListener('click', (event) => { if (event.target === mergeModal || event.target.closest('[data-merge-close]')) { closeMerge(); } });

        /* ---- rules dialog ---- */
        const rulesModal = $('#category-rules');
        function closeRules() { rulesModal.classList.add('hidden'); }
        $('[data-open-rules]').addEventListener('click', () => { rulesModal.classList.remove('hidden'); $('[data-rules-close]', rulesModal).focus(); });
        rulesModal.addEventListener('click', (event) => { if (event.target === rulesModal || event.target.closest('[data-rules-close]')) { closeRules(); } });

        /* ---- clicks inside the tree ---- */
        root.addEventListener('click', (event) => {
            const target = event.target.closest('button');
            if (!target) { return; }
            if (target.matches('[data-new-category]')) { openDialog({ type: root.dataset.kind }); return; }
            const group = target.closest('[data-cat-group]');
            if (target.matches('[data-toggle-subs]')) { toggleGroup(group); return; }
            if (target.matches('[data-add-sub]')) {
                const main = JSON.parse($('[data-cat]', group).dataset.cat);
                toggleGroup(group, true);
                openDialog({ type: main.type, parent: main.id });
                return;
            }
            if (target.matches('[data-open-menu]')) { event.stopPropagation(); openMenu(target); return; }
            if (target.matches('[data-color-dot]')) { event.stopPropagation(); openColorPop(target); return; }
            if (target.matches('[data-unarchive]')) { const cat = catOf(target); postForm(categoryUrl(cfg.urls.archive, cat.type, cat.id), 'POST'); }
        });

        /* ---- drag and drop (computer): asks subcategory or merge, then opens that preview ---- */
        let drag = null;
        const strip = () => $('[data-kind-panel]:not(.hidden) [data-main-strip]');
        let hoverGroup = null;
        let hoverTimer = null;
        function stopHover() { clearTimeout(hoverTimer); hoverGroup = null; }
        // What dropping here could mean: the row under the pointer, its main category, and the allowed actions.
        function dropSpot(event) {
            const group = event.target.closest('[data-cat-group]');
            if (!drag || !group || group.closest('[data-kind-panel]').dataset.kindPanel !== drag.type) { return null; }
            const mainRow = $('[data-cat]', group);
            const row = event.target.closest('[data-cat]') || mainRow;
            const main = JSON.parse(mainRow.dataset.cat);
            const target = JSON.parse(row.dataset.cat);
            const blocked = drag.locked || main.locked || main.id === drag.id || target.id === drag.id;
            return {
                group, main, target,
                element: row === mainRow ? group : row,
                canMove: !blocked && main.parent === null && drag.parent !== main.id,
                canMerge: !blocked,
            };
        }
        function askDrop(cat, spot, x, y) {
            closeFloating();
            const box = floatingBox('w-[300px]');
            box.dataset.dropAsk = '';
            box.append(Object.assign(document.createElement('p'), { className: 'px-2.5 pt-1.5 pb-2 text-xs font-bold text-slate-900', textContent: 'What should happen to ' + cat.name + '?' }));
            if (spot.canMove) { menuItem(box, '↳ Make it a subcategory of ' + spot.main.name, { onClick: () => openMoveCategoryModal(cat.type, cat.id, cat.name, cat.parent, cat.children, spot.main.id) }); }
            menuItem(box, '⇄ Merge it into ' + spot.target.name, { onClick: () => openMerge(cat, spot.target.id) });
            menuItem(box, 'Cancel', { onClick: () => {} });
            placeFloating(box, { getBoundingClientRect: () => ({ bottom: y, left: x }) });
            $('button', box).focus();
        }
        function clearDrag() {
            drag = null;
            stopHover();
            $$('.cat-dragging, .cat-drop-ok, .cat-drop-no').forEach((element) => element.classList.remove('cat-dragging', 'cat-drop-ok', 'cat-drop-no'));
            $$('[data-main-strip]').forEach((element) => element.classList.add('hidden'));
        }
        root.addEventListener('dragstart', (event) => {
            const row = event.target.closest && event.target.closest('[data-cat][draggable="true"]');
            if (!row) { return; }
            drag = JSON.parse(row.dataset.cat);
            event.dataTransfer.effectAllowed = 'move';
            event.dataTransfer.setData('text/plain', String(drag.id));
            setTimeout(() => row.classList.add('cat-dragging'), 0);
            if (drag.parent !== null) { strip().classList.remove('hidden'); }
        });
        root.addEventListener('dragend', clearDrag);
        root.addEventListener('dragover', (event) => {
            if (!drag) { return; }
            const spot = dropSpot(event);
            const mainStrip = event.target.closest('[data-main-strip]');
            $$('.cat-drop-ok, .cat-drop-no').forEach((element) => element !== spot?.element && element.classList.remove('cat-drop-ok', 'cat-drop-no'));
            if (hoverGroup !== (spot?.group ?? null)) {
                stopHover();
                if (spot) {
                    // Resting on a closed category opens it, so a subcategory can be the target.
                    hoverGroup = spot.group;
                    hoverTimer = setTimeout(() => toggleGroup(spot.group, true), 700);
                }
            }
            if (spot) {
                spot.element.classList.toggle('cat-drop-ok', spot.canMerge);
                spot.element.classList.toggle('cat-drop-no', !spot.canMerge);
                if (spot.canMerge) { event.preventDefault(); }
            } else if (mainStrip && drag.parent !== null) {
                event.preventDefault();
                mainStrip.classList.add('bg-indigo-100');
            }
        });
        root.addEventListener('dragleave', (event) => {
            const group = event.target.closest('[data-cat-group]');
            if (group && !group.contains(event.relatedTarget)) {
                [group, ...$$('.cat-drop-ok, .cat-drop-no', group)].forEach((element) => element.classList.remove('cat-drop-ok', 'cat-drop-no'));
            }
            const mainStrip = event.target.closest('[data-main-strip]');
            if (mainStrip) { mainStrip.classList.remove('bg-indigo-100'); }
        });
        root.addEventListener('drop', (event) => {
            if (!drag) { return; }
            const moving = drag;
            const spot = dropSpot(event);
            const toMain = event.target.closest('[data-main-strip]') && moving.parent !== null;
            clearDrag();
            if (spot?.canMerge) {
                event.preventDefault();
                askDrop(moving, spot, event.clientX, event.clientY);
            } else if (toMain) {
                event.preventDefault();
                openMoveCategoryModal(moving.type, moving.id, moving.name, moving.parent, moving.children, '');
            }
        });

        /* ---- start-up ---- */
        let startKind = 'expense';
        try { startKind = sessionStorage.getItem('catKind') || 'expense'; } catch (e) { /* ignore */ }
        if (cfg.reopen && cfg.reopen.type) { startKind = cfg.reopen.type; }
        setKind(startKind === 'personal' ? 'personal' : 'expense');
        if (cfg.reopen && cfg.reopen.type) {
            if (cfg.reopen.parent) { const group = $('[data-kind-panel="' + cfg.reopen.type + '"] [data-drop-main="' + cfg.reopen.parent + '"]'); if (group) { toggleGroup(group, true); } }
            const reopenWhenVisible = (event) => {
                if (event.detail !== 'categories') { return; }
                window.removeEventListener('settings:tab-ready', reopenWhenVisible);
                openDialog({ type: cfg.reopen.type, parent: cfg.reopen.parent ? Number(cfg.reopen.parent) : null, reopen: cfg.reopen });
            };
            window.addEventListener('settings:tab-ready', reopenWhenVisible);
        }
        window.categoryManagerOpenDialog = openDialog;
    })();
</script>
