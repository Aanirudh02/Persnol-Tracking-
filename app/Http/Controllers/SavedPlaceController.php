<?php

namespace App\Http\Controllers;

use App\Models\SavedPlace;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class SavedPlaceController extends Controller
{
    public function index(Request $request): View
    {
        $places = SavedPlace::query()->where('user_id', $request->user()->id)->orderBy('name')->get();

        return view('scooter.places.index', compact('places'));
    }

    public function store(Request $request): RedirectResponse
    {
        SavedPlace::query()->create([...$this->validated($request), 'user_id' => $request->user()->id]);

        return redirect()->route('scooter.places.index')->with('success', 'Place saved.');
    }

    public function update(Request $request, SavedPlace $place): RedirectResponse
    {
        abort_if($place->user_id !== $request->user()->id, 403);

        $place->update($this->validated($request));

        return redirect()->route('scooter.places.index')->with('success', 'Place saved.');
    }

    public function destroy(Request $request, SavedPlace $place): RedirectResponse
    {
        abort_if($place->user_id !== $request->user()->id, 403);

        $place->delete();

        return redirect()->route('scooter.places.index')->with('success', 'Place deleted.');
    }

    /**
     * @return array{name: string, latitude: string, longitude: string, keywords?: string|null}
     */
    private function validated(Request $request): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
            'keywords' => ['nullable', 'string', 'max:255'],
        ]);
    }
}
