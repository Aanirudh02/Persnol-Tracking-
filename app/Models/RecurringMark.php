<?php

namespace App\Models;

use App\Services\RecurringTiming;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The user's decision about entries that repeat. Only decisions are saved here; last dates, amounts and
 * next dates are worked out from the entries each time (RecurringEntries, ComingUpService).
 */
class RecurringMark extends Model
{
    use HasFactory;

    public const BOOKS = ['normal', 'personal', 'income'];

    public const TRACKED = 'tracked';

    public const STOPPED = 'stopped';

    /** Not shown anywhere: its descriptions are not suggested again. */
    public const REFUSED = 'refused';

    public const ITEM = 'item';

    public const CATEGORY = 'category';

    protected $fillable = [
        'user_id',
        'book',
        'match',
        'category_id',
        'personal_category_id',
        'name',
        'match_key',
        'also_keys',
        'refused_keys',
        'every_count',
        'every_unit',
        'usual_amount',
        'next_date',
        'next_date_after',
        'set_by_user',
        'timing_refused',
        'asked_on',
        'stopped_on',
        'stop_reason',
        'paused_on',
        'paused_until',
        'skipped_until',
        'status',
    ];

    protected $casts = [
        'also_keys' => 'array',
        'refused_keys' => 'array',
        'every_count' => 'integer',
        'usual_amount' => 'decimal:2',
        'next_date' => 'date',
        'next_date_after' => 'date',
        'asked_on' => 'date',
        'stopped_on' => 'date',
        'paused_on' => 'date',
        'paused_until' => 'date',
        'skipped_until' => 'date',
        'set_by_user' => 'boolean',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function expenseCategory(): BelongsTo
    {
        return $this->belongsTo(ExpenseCategory::class, 'category_id');
    }

    public function personalCategory(): BelongsTo
    {
        return $this->belongsTo(PersonalExpenseCategory::class, 'personal_category_id');
    }

    /**
     * The category of this mark as it is now: a merged category gives the one that took its place.
     */
    public function bookCategory(): ExpenseCategory|PersonalExpenseCategory|null
    {
        $category = match ($this->book) {
            'normal' => $this->expenseCategory,
            'personal' => $this->personalCategory,
            default => null,
        };

        return $category?->mergeTarget();
    }

    public function timing(): RecurringTiming
    {
        return new RecurringTiming($this->every_count, $this->every_unit);
    }

    /**
     * Every description that belongs to this item.
     *
     * @return array<int, string>
     */
    public function keys(): array
    {
        return $this->match === self::ITEM
            ? array_values(array_unique(array_filter([(string) $this->match_key, ...($this->also_keys ?? [])], fn (string $key): bool => $key !== '')))
            : [];
    }

    public function isStopped(): bool
    {
        return $this->status === self::STOPPED;
    }

    /**
     * On the day in paused_until it runs again by itself.
     */
    public function isPaused(): bool
    {
        return ! $this->isStopped() && $this->paused_on !== null && ($this->paused_until === null || $this->paused_until->isFuture());
    }
}
