<x-app-layout title="Add Vehicle">
    <div class="mx-auto max-w-3xl space-y-3">
        <x-form-header :back="route('vehicles.index')" back-label="Back to Vehicles" title="Add vehicle" subtitle="Scooty, bike or car. Its fuel fills and odometer readings are kept per vehicle." />
        @include('vehicles._form')
    </div>
</x-app-layout>
