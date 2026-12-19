<dialog id="rec-later" class="bulk-dialog" aria-labelledby="rec-later-title">
    <form method="POST" action="" novalidate>
        @csrf
        <input type="hidden" name="status" value="postponed">
        <div class="bulk-dialog-head">
            <h2 id="rec-later-title">Postpone to which day?</h2>
            <button type="button" class="bulk-x" data-rec-close aria-label="Close">&times;</button>
        </div>
        <label><span class="bulk-label" data-rec-name></span>
            <input type="date" name="due_on" required min="{{ today()->toDateString() }}" aria-label="New date" class="bulk-field mt-1">
        </label>
        <div class="bulk-dialog-foot">
            <button type="button" class="bulk-btn" data-rec-close>Cancel</button>
            <button type="submit" class="bulk-btn rec-dark">Postpone</button>
        </div>
    </form>
</dialog>
