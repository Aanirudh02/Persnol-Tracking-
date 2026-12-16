@php $friend = $friend ?? null; @endphp
<div>
    <label class="mb-1 block font-semibold text-slate-700">Name</label>
    <input type="text" name="name" value="{{ old('name', $friend?->name) }}" required class="w-full rounded-xl border border-slate-300 bg-slate-50 px-3.5 py-2.5">
</div>
<div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
    <div>
        <label class="mb-1 block font-semibold text-slate-700">Phone</label>
        <input type="text" name="phone" value="{{ old('phone', $friend?->phone) }}" class="w-full rounded-xl border border-slate-300 bg-slate-50 px-3.5 py-2.5">
    </div>
    <div>
        <label class="mb-1 block font-semibold text-slate-700">Email</label>
        <input type="email" name="email" value="{{ old('email', $friend?->email) }}" class="w-full rounded-xl border border-slate-300 bg-slate-50 px-3.5 py-2.5">
    </div>
</div>
<div>
    <label class="mb-1 block font-semibold text-slate-700">Role</label>
    <select name="user_type" class="w-full rounded-xl border border-slate-300 bg-slate-50 px-3.5 py-2.5">
        <option value="Friend" @selected(old('user_type', $friend?->role) !== 'Not a Friend')>Friend</option>
        <option value="Not a Friend" @selected(old('user_type', $friend?->role) === 'Not a Friend')>Not a Friend</option>
    </select>
</div>
<div>
    <label class="mb-1 block font-semibold text-slate-700">Date of birth</label>
    <input type="date" name="date_of_birth" value="{{ old('date_of_birth', $friend?->date_of_birth?->toDateString()) }}" class="w-full rounded-xl border border-slate-300 bg-slate-50 px-3.5 py-2.5">
</div>
<div>
    <label class="mb-1 block font-semibold text-slate-700">Notes</label>
    <textarea name="notes" rows="3" class="w-full rounded-xl border border-slate-300 bg-slate-50 px-3.5 py-2.5">{{ old('notes', $friend?->notes) }}</textarea>
</div>
