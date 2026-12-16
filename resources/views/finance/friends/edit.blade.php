<x-app-layout title="Edit {{ $friend->name }}">
    <div class="mx-auto max-w-2xl space-y-5">
        <div>
            <a href="{{ route('friends.show', $friend) }}" class="text-sm font-semibold text-slate-500 hover:text-slate-900">&larr; {{ $friend->name }}</a>
            <h1 class="mt-1 text-2xl font-bold text-slate-900">Edit person</h1>
        </div>
        <form action="{{ route('friends.update', $friend) }}" method="POST" class="space-y-4 rounded-2xl border border-slate-200 bg-white p-4 text-sm shadow-sm sm:p-6">
            @csrf
            @method('PUT')
            @include('finance.friends._friend_fields')
            <div class="flex gap-2">
                <button type="submit" class="flex-1 rounded-xl bg-slate-900 py-3 font-semibold text-white hover:bg-slate-700">Save</button>
                <a href="{{ route('friends.show', $friend) }}" class="rounded-xl border border-slate-300 px-5 py-3 font-semibold text-slate-700 hover:bg-slate-50">Cancel</a>
            </div>
        </form>
    </div>
</x-app-layout>
