<?php

namespace App\Models;

use Database\Factories\SavedPlaceFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A place the person keeps: the trip form's search offers it first.
 */
class SavedPlace extends Model
{
    /** @use HasFactory<SavedPlaceFactory> */
    use HasFactory;

    protected $fillable = ['user_id', 'name', 'latitude', 'longitude', 'keywords'];

    protected $casts = ['latitude' => 'float', 'longitude' => 'float'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * The person's places for these words: the name holds them, or they hold one of the "also find by" words.
     * The place with exactly this name comes first, then names, then words.
     *
     * @return array<int, array{label: string, lat: float, lng: float}>
     */
    public static function matching(int $userId, string $query): array
    {
        $words = mb_strtolower(trim($query));
        if ($words === '') {
            return [];
        }

        return static::query()->where('user_id', $userId)->orderBy('id')->get()
            ->map(fn (self $place): array => [$place, $place->rankFor($words)])
            ->filter(fn (array $ranked): bool => $ranked[1] !== null)
            ->sortBy(fn (array $ranked): int => $ranked[1])
            ->map(fn (array $ranked): array => ['label' => $ranked[0]->name, 'lat' => $ranked[0]->latitude, 'lng' => $ranked[0]->longitude])
            ->values()
            ->all();
    }

    private function rankFor(string $words): ?int
    {
        $name = mb_strtolower($this->name);
        if ($name === $words) {
            return 0;
        }
        if (str_contains($name, $words)) {
            return 1;
        }
        foreach (explode(',', mb_strtolower((string) $this->keywords)) as $keyword) {
            if (trim($keyword) !== '' && str_contains($words, trim($keyword))) {
                return 2;
            }
        }

        return null;
    }
}
