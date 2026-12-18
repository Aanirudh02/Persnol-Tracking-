<x-app-layout :title="$expense ? 'Edit approximate expense' : 'Add approximate expense'">
    <div class="mx-auto max-w-3xl space-y-3">
        <x-form-header
            :back="route('approximations.index')"
            back-label="Back to Approximation"
            :title="$expense ? 'Edit approximate expense' : 'Add approximate expense'"
            subtitle="It counts in your totals as “Approx” until you make it real."
        />

        {{-- The other kind: a new one opens its form; a saved one moves there when that form is saved --}}
        <nav class="scroll-tabs" aria-label="Kind">
            @foreach(\App\Services\ApproximateExpenseService::BOOKS as $kind => $label)
                <a href="{{ $kind === $book ? url()->full() : route('approximations.create', array_filter(['book' => $kind, 'approx' => $key])) }}"
                   @class(['ct-tab', 'is-on' => $kind === $book]) @if($kind === $book) aria-current="page" @else data-approx-switch @endif>{{ $label }}</a>
            @endforeach
        </nav>

        <x-expense-form
            approximate
            :kind="$book"
            :mode="$expense ? 'edit' : 'create'"
            form-id="approximate-expense-form"
            :action="$expense ? route('approximations.update', $key) : route('approximations.store', ['book' => $book])"
            :categories="$categories"
            :payment-methods="$paymentMethods"
            :friends="$friends"
            :family-members="$familyMembers"
            :my-part-default="$myPartDefault"
            :record="$expense"
            :values="$values"
            :cancel-url="route('approximations.index')"
        >
            @if($expense)
                <x-slot:receipt><x-saved-photos :expense="$expense" /></x-slot:receipt>
            @endif
        </x-expense-form>
    </div>
</x-app-layout>
