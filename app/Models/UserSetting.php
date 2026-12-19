<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A setting of one person. Settings shared by everybody are in Setting.
 */
class UserSetting extends Model
{
    /** What happens with the user's own part of a personal expense. */
    public const MY_PART = 'my_part';

    public const MY_PART_CHOICES = [
        'ask' => 'Ask each time',
        'adjustment' => 'Always an adjustment',
        'expense' => 'Always a normal expense too',
        'off' => 'Off, save only the personal expense',
    ];

    /** How many notes can be pinned at once, 1 to 10. */
    public const NOTE_PINS = 'note_pins';

    public const NOTE_PINS_DEFAULT = 3;

    public const NOTE_PINS_MOST = 10;

    /** Ended weeks and months whose limit result was closed, e.g. ["normal-week-2026-12-07"] (SpendingLimitService). */
    public const LIMIT_RESULTS_SEEN = 'limit_results_seen';

    protected $fillable = ['user_id', 'key', 'value'];

    protected $casts = ['value' => 'json'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public static function getFor(int $userId, string $key, mixed $default = null): mixed
    {
        return self::query()->where(['user_id' => $userId, 'key' => $key])->first()?->value ?? $default;
    }

    public static function setFor(int $userId, string $key, mixed $value): void
    {
        self::query()->updateOrCreate(['user_id' => $userId, 'key' => $key], ['value' => $value]);
    }
}
