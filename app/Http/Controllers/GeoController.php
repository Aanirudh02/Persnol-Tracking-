<?php

namespace App\Http\Controllers;

use App\Services\Maps\MapProviderInterface;
use App\Services\Maps\MapsUnavailableException;
use Illuminate\Http\Request;

class GeoController extends Controller
{
    public function search(Request $request, MapProviderInterface $maps)
    {
        $q = trim((string) $request->get('q', ''));
        if (strlen($q) < 3) {
            return response()->json([]);
        }

        try {
            return response()->json($maps->searchPlaces($q));
        } catch (MapsUnavailableException $exception) {
            return response()->json(['message' => $exception->getMessage()], 503);
        }
    }

    public function route(Request $request, MapProviderInterface $maps)
    {
        $waypoints = $request->input('waypoints', []);
        if (is_string($waypoints)) {
            $waypoints = json_decode($waypoints, true) ?? [];
        }

        $distance = $maps->routeDistanceKm($waypoints);

        return response()->json([
            'distance_km' => $distance,
        ]);
    }

    public function reverse(Request $request, MapProviderInterface $maps)
    {
        $lat = (float) $request->get('lat');
        $lng = (float) $request->get('lng');
        if (! $lat || ! $lng) {
            return response()->json(['label' => '']);
        }

        $label = $maps->reverseGeocode($lat, $lng);

        return response()->json([
            'label' => $label ?: "Pinned Location ({$lat}, {$lng})",
            'lat' => $lat,
            'lng' => $lng,
        ]);
    }
}
