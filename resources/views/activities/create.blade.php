<x-app-layout title="Add activity">
    <div class="mx-auto max-w-2xl space-y-5">
        <div>
            <a href="{{ route('activities.index') }}" class="hub-more">&larr; Activities</a>
            <h1 class="mt-2 text-2xl font-bold text-slate-900">Add activity</h1>
        </div>
        <section class="rc-card">
            <form method="POST" action="{{ route('activities.store') }}" class="add-form">
                @csrf
                <label class="is-wide"><span>Title</span><input type="text" name="title" required maxlength="150" value="{{ old('title') }}" placeholder="Gym, study, project" class="mc-input"></label>
                <label><span>Date</span><input type="date" name="date" required value="{{ old('date', today()->toDateString()) }}" class="mc-input"></label>
                <label><span>Category</span>
                    <select name="category_id" class="mc-input">
                        <option value="">No category</option>
                        @foreach($categories as $category)
                            <option value="{{ $category->id }}" @selected((string) old('category_id') === (string) $category->id)>{{ $category->name }}</option>
                        @endforeach
                    </select>
                </label>
                <label><span>Start time</span><input type="time" name="start_time" value="{{ old('start_time') }}" data-now class="mc-input"></label>
                <label><span>End time (optional)</span><input type="time" name="end_time" value="{{ old('end_time') }}" class="mc-input"></label>
                <label class="is-wide"><span>Place (optional)</span><input type="text" name="location" maxlength="150" value="{{ old('location') }}" class="mc-input"></label>
                <label class="is-wide"><span>Details (optional)</span><textarea name="description" rows="3" class="mc-input">{{ old('description') }}</textarea></label>
                <button type="submit" class="mc-save is-wide">Save</button>
            </form>
        </section>
    </div>
</x-app-layout>
