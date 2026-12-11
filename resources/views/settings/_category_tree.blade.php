{{-- Normal or personal expense categories as a tree: each main category with its subcategories.
     Expects: $categories (tree order), $type ('expense'|'personal'), $countField, $editFunction, $destroyRoute, $user. --}}
@php
    $tree = app(\App\Services\CategoryTreeService::class);
    $childrenByParent = $categories->whereNotNull('parent_id')->groupBy('parent_id');
    $listedIds = $categories->pluck('id')->all();
    $roots = $categories->filter(fn ($category) => $category->parent_id === null || ! in_array($category->parent_id, $listedIds, true));
    $canManage = fn ($category): bool => $category->user_id
        ? (int) $category->user_id === (int) $user->id
        : ($type === 'personal' || $user->isAdmin());
    $canMove = fn ($category): bool => ($category->user_id ? (int) $category->user_id === (int) $user->id : $user->isAdmin()) && ! $tree->isProtected($category);
@endphp

<div class="grid gap-2 sm:grid-cols-2 md:grid-cols-3">
    @forelse($roots as $root)
        <div class="rounded-xl border border-slate-200 dark:border-slate-800 bg-slate-50 dark:bg-slate-800/50 text-xs {{ $root->is_archived ? 'opacity-60' : '' }}">
            @foreach([$root, ...($childrenByParent[$root->id] ?? collect())->all()] as $category)
                @php
                    $isSub = $category->parent_id !== null && $category->isNot($root);
                    $usedCount = (int) ($category->{$countField} ?? 0);
                @endphp
                <div class="flex items-center justify-between gap-2 px-3.5 py-2 {{ $isSub ? 'pl-7 border-t border-slate-200/70 dark:border-slate-700/60' : '' }}">
                    <div class="flex items-center gap-2 min-w-0">
                        @if($isSub)
                            <span class="text-slate-400">↳</span>
                        @else
                            <span class="w-3 h-3 rounded-full flex-shrink-0" style="background-color: {{ $category->color ?? '#6366f1' }}"></span>
                        @endif
                        <span class="{{ $isSub ? 'font-semibold' : 'font-bold' }} text-slate-800 dark:text-slate-200 truncate">{{ $category->name }}</span>
                        <span class="shrink-0 text-[10px] text-slate-400">{{ $usedCount }} used</span>
                        @if(! $isSub && $category->parent_id !== null)
                            <span class="shrink-0 text-[10px] text-amber-600" title="Its main category is archived">sub</span>
                        @endif
                    </div>
                    @if($canManage($category))
                        <div class="flex items-center gap-2.5 flex-shrink-0">
                            <button type="button" onclick="{{ $editFunction }}({{ $category->id }}, @js($category->name), @js($category->color ?? '#6366f1'))" class="text-[11px] font-bold text-indigo-600 dark:text-indigo-400 hover:underline cursor-pointer">Edit</button>
                            @if($canMove($category))
                                <button type="button" onclick="openMoveCategoryModal(@js($type), {{ $category->id }}, @js($category->name), {{ $category->parent_id ? (int) $category->parent_id : 'null' }}, {{ (int) ($category->children_count ?? 0) }})" class="text-[11px] font-bold text-amber-600 hover:underline cursor-pointer">Move</button>
                            @endif
                            @if($usedCount > 0 || (int) ($category->children_count ?? 0) > 0)
                                <span class="text-[11px] font-bold text-slate-300 cursor-not-allowed" title="{{ $usedCount > 0 ? 'Has expenses, cannot delete' : 'Has subcategories, cannot delete' }}">Delete</span>
                            @else
                                <form action="{{ route($destroyRoute, $category) }}" method="POST" onsubmit="return confirm('Delete this category?');" class="inline">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="text-[11px] font-bold text-rose-500 hover:underline cursor-pointer">Delete</button>
                                </form>
                            @endif
                        </div>
                    @else
                        <span class="text-[10px] font-semibold text-slate-400">Shared</span>
                    @endif
                </div>
            @endforeach
        </div>
    @empty
        <p class="text-xs text-slate-400 italic">No categories yet.</p>
    @endforelse
</div>
