<?php

namespace App\Services;

use App\Models\SavedPlace;
use App\Services\Maps\MapProviderInterface;
use App\Services\Maps\MapsUnavailableException;

/**
 * Place search for trips: the person's saved places first, then the map servers.
 */
class PlaceSearchService
{
    public function __construct(private readonly MapProviderInterface $maps) {}

    /**
     * @return array<int, array{label: string, lat: float, lng: float}>
     *
     * @throws MapsUnavailableException when no saved place matches and no map server answers
     */
    public function search(int $userId, string $query): array
    {
        $saved = SavedPlace::matching($userId, $query);

        try {
            $found = $this->maps->searchPlaces($query);
        } catch (MapsUnavailableException $exception) {
            if ($saved === []) {
                throw $exception;
            }
            $found = [];
        }

        // A map answer on the spot of a saved place adds nothing
        $spot = fn (array $place): string => round($place['lat'], 4).','.round($place['lng'], 4);
        $savedSpots = array_map($spot, $saved);
        $others = array_values(array_filter($found, fn (array $place): bool => ! in_array($spot($place), $savedSpots, true)));

        return array_slice(array_merge($saved, $others), 0, max(8, count($saved)));
    }
}
