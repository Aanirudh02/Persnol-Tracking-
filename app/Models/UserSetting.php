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
        'ask' => 'Ask each time (Adjustment, Normal expense or Neither)',
        'adjustment' => 'Always an adjustment',
        'expense' => 'Always a normal expense too',
        'off' => 'Off: never ask, only save the personal expense',
    ];

    /** Limits for normal expenses, e.g. {"month": 5000, "day": 300} (SpendingLimitService). */
    public const NORMAL_LIMITS = 'normal_limits';

    /** The same for personal expenses. */
    public const PERSONAL_LIMITS = 'personal_limits';

    /** Limits a month by category id, e.g. {"normal": {"12": 3000}, "personal": {"4": 1500}} (SpendingLimitService). */
    public const CATEGORY_LIMITS = 'category_limits';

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
