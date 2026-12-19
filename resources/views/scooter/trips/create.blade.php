<x-app-layout title="Start trip">
    <div class="mx-auto max-w-2xl space-y-5">
        <div>
            <a href="{{ route('scooter.index') }}" class="hub-more">&larr; Trips</a>
            <h1 class="mt-2 text-2xl font-bold text-slate-900">Start trip</h1>
            <p class="text-sm text-slate-500">It starts now. With GPS the distance is worked out when you finish.</p>
        </div>
        <section class="rc-card">
            <form method="POST" action="{{ route('scooter.start') }}" class="add-form" data-trip-form>
                @csrf
                <input type="hidden" name="start_latitude" value="{{ old('start_latitude') }}">
                <input type="hidden" name="start_longitude" value="{{ old('start_longitude') }}">
                <input type="hidden" name="stops" value="{{ old('stops', '[]') }}">
                <label class="is-wide"><span>Trip name (optional)</span><input type="text" name="title" maxlength="150" value="{{ old('title') }}" placeholder="Home to College" class="mc-input"></label>
                <label><span>From</span><input type="text" name="from_label" maxlength="255" value="{{ old('from_label') }}" class="mc-input"></label>
                <label><span>To</span><input type="text" name="to_label" maxlength="255" value="{{ old('to_label') }}" class="mc-input"></label>
                <label><span>Start place</span><input type="text" name="start_address" maxlength="255" value="{{ old('start_address') }}" placeholder="Current Location" class="mc-input"></label>
                <button type="button" class="bulk-btn" data-trip-gps>Use GPS</button>
                <div class="is-wide space-y-2">
                    <div class="space-y-2" data-trip-stops></div>
                    <button type="button" class="bulk-btn" data-trip-add-stop>+ Add stop</button>
                </div>
                <label class="is-check is-wide"><input type="checkbox" name="to_and_fro" value="1" @checked(old('to_and_fro'))> <span>Round trip</span></label>
                <button type="submit" class="mc-save is-wide">Start trip</button>
            </form>
        </section>
    </div>
    <script>
        (function () {
            const form = document.querySelector('[data-trip-form]');
            const stops = form.querySelector('[data-trip-stops]');
            const save = () => {
                form.elements.stops.value = JSON.stringify([...stops.querySelectorAll('input')].map((input) => ({ label: input.value.trim() })).filter((stop) => stop.label));
            };
            const add = (label = '') => {
                const row = document.createElement('div');
                row.className = 'flex gap-2';
                row.innerHTML = '<input type="text" maxlength="255" aria-label="Stop" placeholder="Stop" class="mc-input"><button type="button" class="bulk-btn" aria-label="Remove stop">&times;</button>';
                row.querySelector('input').value = label;
                row.querySelector('button').addEventListener('click', () => { row.remove(); save(); });
                stops.append(row);
                return row.querySelector('input');
            };
            JSON.parse(form.elements.stops.value || '[]').forEach((stop) => add(stop.label));
            stops.addEventListener('input', save);
            form.querySelector('[data-trip-add-stop]').addEventListener('click', () => add().focus());
            form.querySelector('[data-trip-gps]').addEventListener('click', async () => {
                try {
                    const { latitude, longitude } = await window.getCurrentCoordinates();
                    form.elements.start_latitude.value = latitude;
                    form.elements.start_longitude.value = longitude;
                    form.elements.start_address.value = `${latitude.toFixed(5)}, ${longitude.toFixed(5)}`;
                    window.showToast('Start place found.', 'info');
                } catch (error) {
                    window.showToast('GPS: ' + error.message, 'warning');
                }
            });
        })();
    </script>
</x-app-layout>
