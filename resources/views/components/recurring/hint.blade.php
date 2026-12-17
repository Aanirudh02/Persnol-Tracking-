@props(['book', 'except' => null, 'note' => null, 'withReason' => true])
{{-- The last amount of the recurring item this entry belongs to (resources/js/recurring-hint.js). Hidden until there is one. --}}
<div class="rec-hint" data-rec-hint data-url="{{ route('recurring.hint', $book) }}" data-except="{{ $except }}" hidden>
    <span data-rec-hint-text aria-live="polite"></span>
    @if($withReason)
        <button type="button" data-rec-reason-add tabindex="-1" hidden>+ Add reason</button>
        <input type="text" name="amount_change_note" maxlength="255" class="xf-inp xf-sm" data-rec-reason aria-label="Reason for the change" placeholder="Why did it change?" value="{{ $note }}" @if(blank($note)) hidden disabled @endif>
    @endif
</div>
