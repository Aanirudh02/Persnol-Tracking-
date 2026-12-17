<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * An expense or income the user expects. It counts nowhere but in Coming up until it is made real.
 */
class PlannedEntry extends Model
{
    use HasFactory;

    protected $fillable = ['user_id', 'book', 'name', 'amount', 'due_on', 'category_id', 'personal_category_id', 'note', 'done_on'];

    protected $casts = ['amount' => 'decimal:2', 'due_on' => 'date', 'done_on' => 'date'];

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
     * @param  Builder<PlannedEntry>  $query
     */
    public function scopeWaiting(Builder $query, int $userId): void
    {
        $query->where('user_id', $userId)->whereNull('done_on');
    }

    /**
     * After an Add form was saved: the prediction it was opened from is done.
     */
    public static function markReal(int $userId, string $book, mixed $id): void
    {
        if (is_numeric($id)) {
            self::query()->waiting($userId)->where('book', $book)->whereKey((int) $id)->update(['done_on' => today()]);
        }
    }

    /**
     * The category as it is now: a merged category gives the one that took its place.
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
}
