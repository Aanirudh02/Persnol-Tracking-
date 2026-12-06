@props([
    'record' => null,
    'name' => 'images',
    'label' => 'More photos (optional)',
])

{{-- Extra photos for a record: pick several at once; tick a saved one to remove it. --}}
<div {{ $attributes->merge(['class' => 'space-y-2']) }}>
    <label class="mb-1 block text-xs font-semibold text-slate-700 dark:text-slate-300">{{ $label }}</label>
    <input type="file" name="{{ $name }}[]" accept="image/*" multiple
        class="block w-full text-xs text-slate-600 file:mr-3 file:rounded-lg file:border-0 file:bg-slate-900 file:px-3 file:py-1.5 file:text-xs file:font-semibold file:text-white cursor-pointer">
    <p class="text-[11px] text-slate-500">Up to {{ \App\Services\AttachmentService::MAX_FILES_PER_UPLOAD }} photos at a time, 5 MB each.</p>

    @if($record && $record->exists && $record->attachments->isNotEmpty())
        <div class="flex flex-wrap gap-2">
            @foreach($record->attachments as $attachment)
                <label class="relative block">
                    <img src="{{ $attachment->url() }}" alt="Saved photo" loading="lazy"
                        data-lightbox-img="{{ $attachment->url() }}"
                        class="h-16 w-16 rounded-lg border border-slate-200 object-cover cursor-zoom-in">
                    <span class="mt-1 flex items-center gap-1 text-[10px] text-rose-600">
                        <input type="checkbox" name="remove_attachment_ids[]" value="{{ $attachment->id }}"> Remove
                    </span>
                </label>
            @endforeach
        </div>
    @endif
</div>
