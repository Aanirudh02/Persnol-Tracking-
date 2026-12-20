<x-app-layout title="Edit {{ $vehicle->name }}">
    <div class="mx-auto max-w-3xl space-y-3">
        <x-form-header :back="route('vehicles.show', $vehicle)" back-label="Back to {{ $vehicle->name }}" title="Edit {{ $vehicle->name }}" />
        @include('vehicles._form')

        <form action="{{ route('vehicles.destroy', $vehicle) }}" method="POST" class="flex justify-end" onsubmit="return confirm('Remove {{ addslashes($vehicle->name) }}? Its fuel fills and readings stay, without a vehicle.');">
            @csrf
            @method('DELETE')
            <button type="submit" class="tap text-xs font-semibold text-rose-600 hover:underline">Remove this vehicle</button>
        </form>
    </div>
</x-app-layout>
