{{-- My limits in Settings → My choices. $limitBooks: book => label, categories, rows, known (SettingController) --}}
@php $openBook = (string) array_key_first($limitBooks); @endphp
<div class="mc-card" id="limits">
    <form action="{{ route('limits.store') }}" method="POST" id="limits-form">
        @csrf
        <header class="mc-head lim-head">
            <div>
                <h2>My limits</h2>
                <p>Add them one by one. Going over is only a warning. A change counts from the running month, week or day; earlier ones keep the limit they had.</p>
            </div>
            @if(count($limitBooks) > 1)
                <div class="lim-tabs" role="group" aria-label="Limits of">
                    @foreach($limitBooks as $book => $of)
                        <button type="button" data-limit-tab="{{ $book }}" aria-pressed="{{ $book === $openBook ? 'true' : 'false' }}" @class(['ct-tab', 'is-on' => $book === $openBook])>{{ $of['label'] }}</button>
                    @endforeach
                </div>
            @endif
        </header>
        @foreach($limitBooks as $book => $of)
            <div data-limit-book="{{ $book }}" @if($book !== $openBook) hidden @endif>
                @foreach($of['known'] as $id)<input type="hidden" name="known[]" value="{{ $id }}">@endforeach
                <div data-limit-rows>
                    @foreach($of['rows'] as $index => $row)
                        @include('settings._limit_row', ['categories' => $of['categories']])
                    @endforeach
                    {{-- One empty limit is ready. Empty ones are not saved --}}
                    @include('settings._limit_row', ['categories' => $of['categories'], 'index' => 'n'.now()->getTimestampMs(), 'row' => [], 'isNew' => true])
                </div>
                <template>@include('settings._limit_row', ['categories' => $of['categories'], 'index' => '__row__', 'row' => [], 'isNew' => true])</template>
                <div class="lim-add"><button type="button" class="bulk-btn" data-limit-add>+ Add a limit</button></div>
            </div>
        @endforeach
        <footer class="mc-foot">
            <a href="{{ route('limits.index') }}" class="hub-more">See history</a>
            <button type="submit" class="mc-save">Save limits</button>
        </footer>
    </form>
</div>
