{{-- Small questions of the recurring pages. Buttons with data-rec-open="name" open them (resources/js/recurring.js). --}}
<dialog id="rec-own" class="bulk-dialog" aria-labelledby="rec-own-title">
    <form method="dialog" data-no-fe novalidate>
        <div class="bulk-dialog-head">
            <h2 id="rec-own-title">Set my own gap</h2>
            <button type="button" class="bulk-x" data-rec-close aria-label="Close">&times;</button>
        </div>
        <div class="grid grid-cols-[1fr_1.4fr] gap-3">
            <label><span class="bulk-label">Every</span><input type="text" inputmode="numeric" data-own-count class="bulk-field mt-1" value="2" maxlength="3"></label>
            <label><span class="bulk-label">Unit</span>
                <select data-own-unit data-native class="bulk-field mt-1">
                    <option value="day">days</option><option value="week" selected>weeks</option><option value="month">months</option><option value="year">years</option>
                </select>
            </label>
        </div>
        <p class="fe-msg" data-own-error role="alert" hidden>Enter a whole number, 1 or more.</p>
        <div class="bulk-dialog-foot">
            <button type="button" class="bulk-btn" data-rec-close>Cancel</button>
            <button type="submit" class="bulk-btn rec-dark">Use this</button>
        </div>
    </form>
</dialog>

<dialog id="rec-stop" class="bulk-dialog" aria-labelledby="rec-stop-title">
    <form method="POST" action="">
        @csrf
        <div class="bulk-dialog-head">
            <h2 id="rec-stop-title"><span data-rec-name></span> has stopped</h2>
            <button type="button" class="bulk-x" data-rec-close aria-label="Close">&times;</button>
        </div>
        <label><span class="bulk-label">Stopped on</span><input type="date" name="stopped_on" required class="bulk-field mt-1" value="{{ today()->toDateString() }}"></label>
        <label><span class="bulk-label">Reason <small>optional</small></span><input type="text" name="stop_reason" maxlength="255" class="bulk-field mt-1" autocomplete="off"></label>
        <p class="bulk-hint">It moves to Stopped with its history. Its entries are not changed.</p>
        <div class="bulk-dialog-foot">
            <button type="button" class="bulk-btn" data-rec-close>Cancel</button>
            <button type="submit" class="bulk-btn rec-dark">Save</button>
        </div>
    </form>
</dialog>

<dialog id="rec-pause" class="bulk-dialog" aria-labelledby="rec-pause-title">
    <form method="POST" action="">
        @csrf
        <div class="bulk-dialog-head">
            <h2 id="rec-pause-title">Pause <span data-rec-name></span></h2>
            <button type="button" class="bulk-x" data-rec-close aria-label="Close">&times;</button>
        </div>
        <label><span class="bulk-label">Runs again on <small>optional</small></span><input type="date" name="paused_until" min="{{ today()->addDay()->toDateString() }}" class="bulk-field mt-1"></label>
        <p class="bulk-hint">Leave it empty to pause until you resume it. Dates missed in between are skipped.</p>
        <div class="bulk-dialog-foot">
            <button type="button" class="bulk-btn" data-rec-close>Cancel</button>
            <button type="submit" class="bulk-btn rec-dark">Pause</button>
        </div>
    </form>
</dialog>

<dialog id="rec-start" class="bulk-dialog" aria-labelledby="rec-start-title">
    <form method="POST" action="">
        @csrf
        <div class="bulk-dialog-head">
            <h2 id="rec-start-title">Start <span data-rec-name></span> again</h2>
            <button type="button" class="bulk-x" data-rec-close aria-label="Close">&times;</button>
        </div>
        <label><span class="bulk-label">Next date</span><input type="date" name="next_date" required class="bulk-field mt-1"></label>
        <div class="bulk-dialog-foot">
            <button type="button" class="bulk-btn" data-rec-close>Cancel</button>
            <button type="submit" class="bulk-btn rec-dark">Start again</button>
        </div>
    </form>
</dialog>

<dialog id="rec-reason" class="bulk-dialog" aria-labelledby="rec-reason-title">
    <form method="POST" action="">
        @csrf
        @method('PUT')
        <div class="bulk-dialog-head">
            <h2 id="rec-reason-title">Why did the amount change?</h2>
            <button type="button" class="bulk-x" data-rec-close aria-label="Close">&times;</button>
        </div>
        <p class="bulk-count" data-rec-name></p>
        <label><span class="bulk-label">Reason</span><input type="text" name="amount_change_note" maxlength="255" class="bulk-field mt-1" autocomplete="off" placeholder="e.g. New plan, price went up"></label>
        <div class="bulk-dialog-foot">
            <button type="button" class="bulk-btn" data-rec-close>Cancel</button>
            <button type="submit" class="bulk-btn rec-dark">Save</button>
        </div>
    </form>
</dialog>
