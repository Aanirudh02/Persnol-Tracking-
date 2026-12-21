<?php

namespace App\Services\Maps;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class OsmMapProvider implements MapProviderInterface
{
    /**
     * @throws MapsUnavailableException when no map server answers and nothing is known
     */
    public function searchPlaces(string $query): array
    {
        $query = $this->normalizeQuery($query);
        if (strlen($query) < 2) {
            return [];
        }

        // Layer 1: places of the person's own trips, always read fresh
        // Layer 2: live OSM search (Photon + Nominatim), kept for a long time
        $live = $this->liveResults($query);
        $results = $this->rankResults($query, array_merge(
            $this->searchHistoryPlaces($query),
            $live ?? []
        ));

        // Layer 3: shorter forms of the words, if the whole phrase found nothing
        if ($results === [] && $live !== null) {
            // Each variant costs two live HTTP calls, so only try the most useful few
            foreach (array_slice($this->queryVariants($query), 0, 4) as $variant) {
                $results = $this->rankResults($variant, array_merge(
                    $this->searchHistoryPlaces($variant),
                    $this->liveResults($variant) ?? []
                ));
                if ($results !== []) {
                    break;
                }
            }
        }

        if ($results === [] && $live === null) {
            throw new MapsUnavailableException('The map search is not answering. Try again in a moment.');
        }

        return $results;
    }

    /**
     * The answers of the free map servers. A full answer is kept, so the same words are not asked again.
     *
     * @return array<int, array{label: string, lat: float, lng: float}>|null null when no server answered
     */
    protected function liveResults(string $query): ?array
    {
        $cacheKey = 'geo:live:v1:'.md5(mb_strtolower($query));
        $cached = Cache::get($cacheKey);
        if (is_array($cached)) {
            return $cached;
        }

        $photon = $this->searchPhoton($query);
        $nominatim = $this->searchNominatim($query);
        if ($photon === null && $nominatim === null) {
            return null;
        }

        $results = array_merge($photon ?? [], $nominatim ?? []);
        if ($photon !== null && $nominatim !== null) {
            Cache::put($cacheKey, $results, $results === [] ? now()->addDay() : now()->addDays(30));
        }

        return $results;
    }

    /**
     * Dynamically finds places previously logged in scooter trips matching the query.
     *
     * @return array<int, array{label: string, lat: float, lng: float}>
     */
    protected function searchHistoryPlaces(string $query): array
    {
        try {
            $term = trim($query);
            if (strlen($term) < 2) {
                return [];
            }

            $userId = auth()->id();
            if (! $userId) {
                return [];
            }

            $rows = DB::table('scooter_trips')
                ->select(['from_label', 'start_address', 'start_latitude', 'start_longitude', 'to_label', 'end_address', 'end_latitude', 'end_longitude', 'stops'])
                ->where('user_id', $userId)
                ->where(function ($q) use ($term) {
                    $q->whereLike('from_label', "%{$term}%")
                        ->orWhereLike('to_label', "%{$term}%")
                        ->orWhereLike('start_address', "%{$term}%")
                        ->orWhereLike('end_address', "%{$term}%")
                        ->orWhereLike('stops', "%{$term}%");
                })
                ->limit(20)
                ->get();

            $results = [];
            foreach ($rows as $r) {
                if (! empty($r->from_label) && $r->start_latitude && $r->start_longitude && stripos((string) $r->from_label, $term) !== false) {
                    $results[] = [
                        'label' => (string) $r->from_label,
                        'lat' => (float) $r->start_latitude,
                        'lng' => (float) $r->start_longitude,
                    ];
                }
                if (! empty($r->to_label) && $r->end_latitude && $r->end_longitude && stripos((string) $r->to_label, $term) !== false) {
                    $results[] = [
                        'label' => (string) $r->to_label,
                        'lat' => (float) $r->end_latitude,
                        'lng' => (float) $r->end_longitude,
                    ];
                }
                if (! empty($r->stops)) {
                    $stops = json_decode((string) $r->stops, true);
                    if (is_array($stops)) {
                        foreach ($stops as $s) {
                            if (! empty($s['label']) && ! empty($s['lat']) && ! empty($s['lng']) && stripos((string) $s['label'], $term) !== false) {
                                $results[] = [
                                    'label' => (string) $s['label'],
                                    'lat' => (float) $s['lat'],
                                    'lng' => (float) $s['lng'],
                                ];
                            }
                        }
                    }
                }
            }

            return collect($results)
                ->unique(fn ($row) => round($row['lat'], 4).','.round($row['lng'], 4))
                ->values()
                ->all();
        } catch (\Throwable $e) {
            return [];
        }
    }

    public function routeDistanceKm(array $waypoints): ?float
    {
        $points = array_values(array_filter($waypoints, fn ($w) => isset($w['lat'], $w['lng'])));
        if (count($points) < 2) {
            return null;
        }

        $coords = collect($points)
            ->map(fn ($w) => round((float) $w['lng'], 5).','.round((float) $w['lat'], 5))
            ->implode(';');

        $cacheKey = 'geo:route:v3:'.md5($coords);

        $cached = Cache::get($cacheKey);
        if (is_numeric($cached)) {
            return (float) $cached;
        }

        try {
            $response = Http::withHeaders([
                'User-Agent' => 'LifeTracker/1.0 (personal scooter tracker)',
            ])
                ->timeout(12)
                ->get("https://router.project-osrm.org/route/v1/driving/{$coords}", [
                    'overview' => 'false',
                ]);

            if (! $response->successful()) {
                return null;
            }

            $meters = data_get($response->json(), 'routes.0.distance');
            if ($meters === null) {
                return null;
            }

            $km = round(((float) $meters) / 1000, 2);
            Cache::put($cacheKey, $km, now()->addDays(90));

            return $km;
        } catch (\Throwable $e) {
            Log::warning('OSRM route failed: '.$e->getMessage());

            return null;
        }
    }

    /**
     * @param  array<int, array{label: string, lat: float, lng: float}>  $rows
     * @return array<int, array{label: string, lat: float, lng: float}>
     */
    protected function rankResults(string $query, array $rows): array
    {
        if ($rows === []) {
            return [];
        }

        $tokens = $this->importantTokens($query);
        $postcodes = $this->extractPostcodes($query);
        $biasLat = (float) config('services.maps.bias_lat', 11.0168);
        $biasLng = (float) config('services.maps.bias_lng', 76.9558);
        $q = mb_strtolower($query);

        return collect($rows)
            ->filter(fn ($row) => ! empty($row['label']) && ! empty($row['lat']) && ! empty($row['lng']))
            ->unique(fn ($row) => round($row['lat'], 4).','.round($row['lng'], 4))
            ->map(function ($row) use ($tokens, $postcodes, $biasLat, $biasLng, $q) {
                $label = mb_strtolower($row['label']);
                $tokenHits = 0;
                foreach ($tokens as $token) {
                    if (str_contains($label, $token)) {
                        $tokenHits++;
                    }
                }
                $postcodeHits = 0;
                foreach ($postcodes as $code) {
                    if (str_contains($label, $code)) {
                        $postcodeHits += 2;
                    }
                }
                $distanceKm = $this->haversineKm($biasLat, $biasLng, (float) $row['lat'], (float) $row['lng']);
                $score = ($tokenHits * 35) + ($postcodeHits * 80) - min($distanceKm, 200);

                if (str_contains($q, 'tex park') || str_contains($q, 'texpark')) {
                    if (str_contains($label, 'tex park') || str_contains($label, 'texpark')) {
                        $score += 120;
                    }
                    if (str_contains($label, 'urolog') || str_contains($label, 'hospital') || str_contains($label, 'clinic')) {
                        $score -= 200;
                    }
                }
                if (str_contains($q, 'goldwin') && str_contains($label, 'goldwin')) {
                    $score += 100;
                }
                if (str_contains($q, 'dmart') || str_contains($q, 'd mart')) {
                    if (str_contains($label, 'dmart') || str_contains($label, 'd mart')) {
                        $score += 180;
                    }
                    if (str_contains($label, 'coimbatore') || str_contains($label, 'chinniyampalayam')) {
                        $score += 80;
                    }
                }
                if (str_contains($q, '641062') && str_contains($label, '641062')) {
                    $score += 100;
                }
                if (str_contains($q, '641014') && str_contains($label, '641014')) {
                    $score += 100;
                }
                if (str_contains($q, 'chinni') && str_contains($label, 'pollachi') && ! str_contains($label, 'coimbatore')) {
                    $score -= 150;
                }

                $row['_score'] = $score;

                return $row;
            })
            ->sortByDesc('_score')
            ->map(fn ($row) => [
                'label' => $row['label'],
                'lat' => (float) $row['lat'],
                'lng' => (float) $row['lng'],
            ])
            ->values()
            ->take(8)
            ->all();
    }

    /**
     * @return array<int, string>
     */
    protected function extractPostcodes(string $query): array
    {
        preg_match_all('/\b(\d{6})\b/', $query, $matches);

        return array_values(array_unique($matches[1] ?? []));
    }

    /**
     * @return array<int, string>
     */
    protected function importantTokens(string $query): array
    {
        $stop = ['post', 'the', 'and', 'near', 'road', 'street', 'india', 'tamil', 'nadu', 'west', 'east'];
        $parts = preg_split('/[\s,]+/', mb_strtolower($query)) ?: [];

        return collect($parts)
            ->map(fn ($p) => trim($p))
            ->filter(fn ($p) => strlen($p) >= 4 && ! in_array($p, $stop, true) && ! ctype_digit($p))
            ->unique()
            ->values()
            ->all();
    }

    protected function haversineKm(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $earth = 6371;
        $dLat = deg2rad($lat2 - $lat1);
        $dLng = deg2rad($lng2 - $lng1);
        $a = sin($dLat / 2) ** 2
            + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLng / 2) ** 2;

        return 2 * $earth * asin(min(1, sqrt($a)));
    }

    protected function searchPhoton(string $query): ?array
    {
        try {
            $response = Http::withHeaders([
                'User-Agent' => 'LifeTracker/1.0 (personal scooter tracker)',
                'Accept' => 'application/json',
            ])
                ->timeout(5)
                ->get('https://photon.komoot.io/api/', [
                    'q' => $query,
                    'limit' => 8,
                    'lang' => 'en',
                    'lat' => (float) config('services.maps.bias_lat', 11.0168),
                    'lon' => (float) config('services.maps.bias_lng', 76.9558),
                ]);

            if (! $response->successful()) {
                return null;
            }

            return collect($response->json('features') ?? [])
                ->map(function ($feature) {
                    $props = $feature['properties'] ?? [];
                    $coords = $feature['geometry']['coordinates'] ?? null;
                    if (! is_array($coords) || count($coords) < 2) {
                        return null;
                    }

                    $parts = array_filter([
                        $props['name'] ?? null,
                        $props['street'] ?? null,
                        $props['housenumber'] ?? null,
                        $props['district'] ?? null,
                        $props['city'] ?? ($props['town'] ?? ($props['village'] ?? null)),
                        $props['county'] ?? null,
                        $props['state'] ?? null,
                        $props['postcode'] ?? null,
                        $props['country'] ?? null,
                    ]);

                    $label = implode(', ', array_unique(array_map('strval', $parts)));
                    if ($label === '') {
                        return null;
                    }

                    return [
                        'label' => $label,
                        'lat' => (float) $coords[1],
                        'lng' => (float) $coords[0],
                    ];
                })
                ->filter()
                ->values()
                ->all();
        } catch (\Throwable $e) {
            Log::warning('Photon search failed: '.$e->getMessage());

            return null;
        }
    }

    protected function searchNominatim(string $query): ?array
    {
        try {
            $response = Http::withHeaders([
                'User-Agent' => 'LifeTracker/1.0 (personal scooter tracker; contact: local)',
                'Accept' => 'application/json',
            ])
                ->timeout(5)
                ->get('https://nominatim.openstreetmap.org/search', [
                    'q' => $query,
                    'format' => 'json',
                    'addressdetails' => 1,
                    'limit' => 8,
                    'countrycodes' => 'in',
                    'viewbox' => '76.70,11.20,77.20,10.80',
                    'bounded' => 0,
                ]);

            if (! $response->successful()) {
                return null;
            }

            return collect($response->json() ?? [])
                ->map(fn ($row) => [
                    'label' => $this->formatNominatimLabel($row),
                    'lat' => (float) ($row['lat'] ?? 0),
                    'lng' => (float) ($row['lon'] ?? 0),
                ])
                ->filter(fn ($row) => $row['label'] !== '' && $row['lat'] && $row['lng'])
                ->values()
                ->all();
        } catch (\Throwable $e) {
            Log::warning('Nominatim search failed: '.$e->getMessage());

            return null;
        }
    }

    /**
     * @return array<int, string>
     */
    protected function queryVariants(string $query): array
    {
        $variants = [];
        $q = trim($query);

        // 1. Generic token & punctuation decomposition
        $clean = preg_replace('/[,\-\/]+/', ' ', $q) ?? $q;
        $clean = trim(preg_replace('/\s+/', ' ', $clean) ?? '');

        // Suffix with regional context
        $variants[] = $clean.' Coimbatore';
        $variants[] = $clean.' Tamil Nadu';

        // Comma-separated parts (e.g. "Coffee Meet, Kalapatti")
        $commaParts = array_values(array_filter(array_map('trim', explode(',', $q))));
        if (count($commaParts) >= 2) {
            $first = $commaParts[0];
            $second = $commaParts[1];
            $variants[] = $first.' '.$second.' Coimbatore';
            $variants[] = $first.' Coimbatore';
            $variants[] = $second.' Coimbatore';
        }

        // Multi-word slices
        $words = explode(' ', $clean);
        if (count($words) >= 3) {
            $variants[] = implode(' ', array_slice($words, 0, 2)).' Coimbatore';
            $variants[] = implode(' ', array_slice($words, 0, 2)).' '.end($words);
            $variants[] = implode(' ', array_slice($words, -2)).' Coimbatore';
        } elseif (count($words) === 2) {
            $variants[] = $words[0].' '.$words[1].' Coimbatore';
            $variants[] = $words[0].' Coimbatore';
            $variants[] = $words[1].' Coimbatore';
        }

        // Remove filler prepositions ("near", "opp", "opposite", "beside", "behind", "next to")
        $withoutFillers = preg_replace('/\b(near|opp|opposite|beside|behind|next to)\b/i', '', $clean);
        $withoutFillers = trim(preg_replace('/\s+/', ' ', $withoutFillers ?? '') ?? '');
        if ($withoutFillers !== '' && $withoutFillers !== $clean) {
            $variants[] = $withoutFillers;
            $variants[] = $withoutFillers.' Coimbatore';
        }

        // Specific high-frequency shorthands
        if (stripos($query, 'dmart') !== false || stripos($query, 'd mart') !== false) {
            $variants[] = 'DMart Chinniyampalayam Coimbatore Tamil Nadu';
            $variants[] = 'DMart Coimbatore Tamil Nadu';
        }
        if (stripos($query, 'Chinni') !== false || stripos($query, 'Goldwin') !== false || stripos($query, '641062') !== false) {
            $variants[] = 'Chinniyampalayam Coimbatore 641062';
            $variants[] = 'Goldwins Chinniyampalayam Coimbatore';
        }
        if (stripos($query, 'Tex Park') !== false || stripos($query, 'Texpark') !== false || stripos($query, '641014') !== false) {
            $variants[] = 'Tex Park Road Nehru Nagar West Coimbatore 641014';
            $variants[] = 'Nehru Nagar West Coimbatore 641014';
        }
        if (stripos($query, 'ngp') !== false || stripos($query, 'n.g.p') !== false) {
            $variants[] = 'Dr NGP College Kalapatti Road Coimbatore';
            $variants[] = 'Dr NGP Institute of Technology Coimbatore';
        }
        if (stripos($query, 'kalapat') !== false) {
            $variants[] = 'Kalapatti Coimbatore';
            $variants[] = 'Kalapatti Main Road Coimbatore';
        }
        if (stripos($query, 'mahil') !== false) {
            $variants[] = 'Mahil Pharmacy Kalapatti Road Coimbatore';
        }

        return array_values(array_unique(array_filter($variants, fn ($v) => strlen(trim($v)) >= 3)));
    }

    public function reverseGeocode(float $lat, float $lng): ?string
    {
        $cacheKey = 'geo:reverse:'.round($lat, 4).','.round($lng, 4);
        $cached = Cache::get($cacheKey);
        if (is_string($cached) && $cached !== '') {
            return $cached;
        }

        try {
            $response = Http::withHeaders([
                'User-Agent' => 'LifeTracker/1.0 (personal scooter tracker; contact: local)',
                'Accept' => 'application/json',
            ])
                ->timeout(8)
                ->get('https://nominatim.openstreetmap.org/reverse', [
                    'format' => 'json',
                    'lat' => $lat,
                    'lon' => $lng,
                    'addressdetails' => 1,
                ]);

            if (! $response->successful()) {
                return null;
            }

            $label = $this->formatNominatimLabel($response->json() ?? []);
            if ($label !== '') {
                Cache::put($cacheKey, $label, now()->addDays(90));

                return $label;
            }

            return null;
        } catch (\Throwable $e) {
            Log::warning('Reverse geocode failed: '.$e->getMessage());

            return null;
        }
    }

    protected function normalizeQuery(string $query): string
    {
        $query = trim(preg_replace('/\s+/', ' ', $query) ?? '');
        $query = preg_replace('/\bD\s*[-]?\s*Mart\b/i', 'DMart', $query) ?? $query;
        $query = preg_replace('/\bChinniampalayam\b/i', 'Chinniyampalayam', $query) ?? $query;
        $query = preg_replace('/\bKalapati\b/i', 'Kalapatti', $query) ?? $query;
        $query = preg_replace('/\bTamilnadu\b/i', 'Tamil Nadu', $query) ?? $query;

        return $query;
    }

    /**
     * @param  array<string, mixed>  $row
     */
    protected function formatNominatimLabel(array $row): string
    {
        $address = $row['address'] ?? [];
        $parts = array_filter([
            trim(implode(' ', array_filter([
                $address['house_number'] ?? null,
                $address['road'] ?? null,
            ]))),
            $address['building'] ?? null,
            $address['neighbourhood'] ?? ($address['suburb'] ?? ($address['hamlet'] ?? null)),
            $address['city_district'] ?? null,
            $address['city'] ?? ($address['town'] ?? ($address['village'] ?? null)),
            $address['state'] ?? null,
            $address['postcode'] ?? null,
            $address['country'] ?? null,
        ]);

        return implode(', ', array_unique($parts)) ?: (string) ($row['display_name'] ?? '');
    }
}
