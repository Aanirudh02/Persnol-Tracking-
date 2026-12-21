<x-app-layout title="Saved places">
    <div class="space-y-6">
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
            <div>
                <a href="{{ route('scooter.index') }}" class="text-sm font-semibold text-slate-600 dark:text-slate-300 hover:underline">&larr; Back to trips</a>
                <h1 class="text-2xl font-bold tracking-tight text-slate-900 dark:text-white mt-2">Saved places</h1>
                <p class="text-sm text-slate-500">The place search of a trip shows these first.</p>
            </div>
            <button type="button" onclick="openPlace()" class="px-4 py-2 rounded-xl bg-slate-900 hover:bg-slate-800 text-white font-semibold text-sm shadow-sm transition">+ Add place</button>
        </div>

        <div class="bg-white dark:bg-slate-900 rounded-3xl border border-slate-200/80 dark:border-slate-800 shadow-sm overflow-hidden">
            @if($places->isEmpty())
                <p class="text-center py-12 text-slate-400 text-sm">No saved places yet. Add the places you go to often.</p>
            @else
                <div class="rc-scroll">
                    <table class="rc">
                        <thead>
                            <tr><th>Place</th><th>Map</th><th class="rc-act">Actions</th></tr>
                        </thead>
                        <tbody>
                            @foreach($places as $place)
                                <tr>
                                    <td>
                                        <span class="font-semibold">{{ $place->name }}</span>
                                        @if($place->keywords)
                                            <small>Also: {{ $place->keywords }}</small>
                                        @endif
                                    </td>
                                    <td><a href="https://www.google.com/maps/search/?api=1&query={{ $place->latitude }},{{ $place->longitude }}" target="_blank" rel="noopener" class="tap font-semibold text-blue-600 hover:underline whitespace-nowrap">See on map</a></td>
                                    <td class="rc-act">
                                        <x-row-actions :title="$place->name">
                                            <x-action-item onclick="openPlace({{ Js::from(['action' => route('scooter.places.update', $place), 'name' => $place->name, 'latitude' => $place->latitude, 'longitude' => $place->longitude, 'keywords' => $place->keywords]) }})">Edit</x-action-item>
                                            <x-action-item :action="route('scooter.places.destroy', $place)" method="DELETE" danger :ask="[
                                                'title' => 'Delete this place?', 'message' => $place->name, 'field' => 'confirmed',
                                                'choices' => [['value' => '1', 'label' => 'Delete', 'detail' => 'Trips that used it stay as they are.', 'tone' => 'danger']],
                                            ]">Delete</x-action-item>
                                        </x-row-actions>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
    </div>

    <div id="place-modal" class="hidden fixed inset-0 z-50 bg-black/60 backdrop-blur-sm flex items-center justify-center p-4" onclick="if(event.target === this) closePlace()">
        <div class="bg-white dark:bg-slate-900 rounded-3xl p-6 max-w-md w-full max-h-[90vh] overflow-y-auto border border-slate-200 dark:border-slate-800 shadow-2xl space-y-4">
            <div class="flex items-center justify-between border-b border-slate-100 dark:border-slate-800 pb-3">
                <h3 id="place-modal-title" class="font-bold text-base text-slate-900 dark:text-white">Add place</h3>
                <button type="button" onclick="closePlace()" aria-label="Close" class="text-slate-400 hover:text-slate-600 text-2xl font-bold cursor-pointer">&times;</button>
            </div>
            <form id="place-form" action="{{ route('scooter.places.store') }}" method="POST" class="space-y-4 text-sm">
                @csrf
                <input type="hidden" name="_method" id="place-method" value="POST">
                <div>
                    <label for="place-name" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Name *</label>
                    <input type="text" name="name" id="place-name" required maxlength="255" placeholder="e.g. Home" class="w-full px-3 py-2.5 rounded-xl border border-slate-300 dark:border-slate-700 bg-slate-50 dark:bg-slate-800">
                </div>
                <div class="relative">
                    <label for="place-find" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Find on the map</label>
                    <input type="text" id="place-find" autocomplete="off" placeholder="Type a street or a place and pick one" class="w-full px-3 py-2.5 rounded-xl border border-slate-300 dark:border-slate-700 bg-slate-50 dark:bg-slate-800">
                    <div id="place-suggest" class="geo-suggest hidden"></div>
                    <input type="hidden" id="place-found-lat">
                    <input type="hidden" id="place-found-lng">
                </div>
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label for="place-latitude" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Latitude *</label>
                        <input type="number" step="any" min="-90" max="90" name="latitude" id="place-latitude" required class="w-full px-3 py-2.5 rounded-xl border border-slate-300 dark:border-slate-700 bg-slate-50 dark:bg-slate-800">
                    </div>
                    <div>
                        <label for="place-longitude" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Longitude *</label>
                        <input type="number" step="any" min="-180" max="180" name="longitude" id="place-longitude" required class="w-full px-3 py-2.5 rounded-xl border border-slate-300 dark:border-slate-700 bg-slate-50 dark:bg-slate-800">
                    </div>
                </div>
                <div>
                    <label for="place-keywords" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Also find by (optional)</label>
                    <input type="text" name="keywords" id="place-keywords" maxlength="255" placeholder="Short words, with commas: home, amma" class="w-full px-3 py-2.5 rounded-xl border border-slate-300 dark:border-slate-700 bg-slate-50 dark:bg-slate-800">
                </div>
                <div class="flex items-center justify-end gap-2 pt-2 border-t border-slate-100 dark:border-slate-800">
                    <button type="button" onclick="closePlace()" class="px-4 py-2.5 rounded-xl text-slate-500 hover:bg-slate-100 dark:hover:bg-slate-800 font-semibold cursor-pointer">Cancel</button>
                    <button type="submit" class="px-5 py-2.5 rounded-xl bg-slate-900 hover:bg-slate-800 text-white font-semibold shadow-sm transition cursor-pointer">Save place</button>
                </div>
            </form>
        </div>
    </div>

    <script>
        function openPlace(place = null) {
            const form = document.getElementById('place-form');
            form.reset();
            form.action = place ? place.action : @js(route('scooter.places.store'));
            document.getElementById('place-method').value = place ? 'PUT' : 'POST';
            document.getElementById('place-modal-title').textContent = place ? 'Edit place' : 'Add place';
            document.getElementById('place-name').value = place?.name ?? '';
            document.getElementById('place-latitude').value = place?.latitude ?? '';
            document.getElementById('place-longitude').value = place?.longitude ?? '';
            document.getElementById('place-keywords').value = place?.keywords ?? '';
            document.getElementById('place-suggest').classList.add('hidden');
            document.getElementById('place-modal').classList.remove('hidden');
        }

        function closePlace() {
            document.getElementById('place-modal').classList.add('hidden');
        }

        document.addEventListener('DOMContentLoaded', () => {
            window.bindPlaceAutocomplete('place-find', 'place-suggest', { lat: 'place-found-lat', lng: 'place-found-lng' }, () => {
                document.getElementById('place-latitude').value = document.getElementById('place-found-lat').value;
                document.getElementById('place-longitude').value = document.getElementById('place-found-lng').value;
            });
        });
    </script>
</x-app-layout>
