<div class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
    <div class="px-6 py-4 border-b border-slate-100">
        <h2 class="text-lg font-semibold text-slate-900">Money received categories</h2>
        <p class="text-sm text-slate-500 mt-1">Archived categories stay assignable but are excluded from totals.</p>
    </div>
    <div class="p-6 text-sm">
        @forelse($incomeCategories ?? [] as $cat)
            <div class="flex items-center justify-between py-1.5 border-b border-slate-50">
                <span>{{ $cat->name }} @if($cat->is_archived)<span class="text-xs text-slate-400">Archived</span>@endif</span>
                @if(($cat->user_id && (int) $cat->user_id === auth()->id()) || auth()->user()->isAdmin())
                    <form action="{{ route('categories.archive', ['type' => 'income', 'id' => $cat->id]) }}" method="POST">@csrf
                        <button class="text-xs font-semibold text-slate-600 hover:underline">{{ $cat->is_archived ? 'Unarchive' : 'Archive' }}</button>
                    </form>
                @else
                    <span class="text-xs text-slate-400">Shared</span>
                @endif
            </div>
        @empty
            <p class="text-xs text-slate-400 italic">No categories yet.</p>
        @endforelse
    </div>
</div>
