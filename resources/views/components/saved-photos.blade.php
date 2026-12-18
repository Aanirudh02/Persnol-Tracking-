@props(['expense'])
{{-- The receipt and photos saved with an expense, with a Remove tick for each photo. For its Edit form. --}}
@if($expense->receipt_image)
    <a href="{{ \App\Services\CloudinaryService::url($expense->receipt_image) }}" target="_blank" rel="noopener" class="mt-2 inline-block text-xs font-semibold text-pink-700 underline">View current receipt</a>
@endif
@if($expense->attachments->filter(fn ($attachment) => $attachment->url)->isNotEmpty())
    <div class="mt-2 flex flex-wrap gap-2">
        @foreach($expense->attachments->filter(fn ($attachment) => $attachment->url) as $attachment)
            <label class="block">
                <img src="{{ $attachment->url }}" alt="Saved photo" loading="lazy" data-lightbox-img="{{ $attachment->url }}" class="h-16 w-16 rounded-lg border border-slate-200 object-cover cursor-zoom-in">
                <span class="mt-1 flex items-center gap-1 text-[10px] text-rose-600"><input type="checkbox" name="remove_attachment_ids[]" value="{{ $attachment->id }}"> Remove</span>
            </label>
        @endforeach
    </div>
@endif
