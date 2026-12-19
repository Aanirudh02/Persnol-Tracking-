<div class="mc-card">
    <header class="mc-head">
        <h2>My choices</h2>
        <p>Only for you. Other people who log in have their own.</p>
    </header>
    <form action="{{ route('settings.choices') }}" method="POST">
        @csrf
        <section class="mc-part">
            <div class="mc-text">
                <label for="my-part">My part of a personal expense</label>
                <p>What the money you paid yourself becomes when you save a personal expense: an adjustment, a normal expense too, or neither.</p>
            </div>
            <div class="mc-control">
                <select id="my-part" name="my_part" required class="mc-input">
                    @foreach(App\Models\UserSetting::MY_PART_CHOICES as $value => $label)
                        <option value="{{ $value }}" @selected(old('my_part', $myPart) === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
        </section>

        <section class="mc-part">
            <div class="mc-text">
                <label for="note-pins">Pinned notes</label>
                <p>How many notes you can pin, up to {{ App\Models\UserSetting::NOTE_PINS_MOST }}.</p>
            </div>
            <div class="mc-control">
                <select id="note-pins" name="note_pins" required class="mc-input">
                    @foreach(range(1, App\Models\UserSetting::NOTE_PINS_MOST) as $number)
                        <option value="{{ $number }}" @selected((int) old('note_pins', $notePins) === $number)>{{ $number }}</option>
                    @endforeach
                </select>
            </div>
        </section>

        <footer class="mc-foot"><button type="submit" class="mc-save">Save</button></footer>
    </form>
</div>
@if($limitBooks !== [])
    @include('settings._limits')
@endif
