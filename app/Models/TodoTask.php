<?php

namespace App\Models;

use App\Models\Concerns\HasAttachments;
use Database\Factories\TodoTaskFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A thing to do: high, medium, low or a typed priority, an end date if there is one, and not done, postponed or done.
 */
class TodoTask extends Model
{
    /** @use HasFactory<TodoTaskFactory> */
    use HasAttachments, HasFactory;

    public const PRIORITIES = ['high' => 'High', 'medium' => 'Medium', 'low' => 'Low'];

    public const STATUSES = ['open' => 'Not done', 'postponed' => 'Postponed', 'done' => 'Done'];

    protected $fillable = ['user_id', 'title', 'description', 'purpose', 'for_whom', 'place', 'take_along', 'priority', 'due_on', 'done_at', 'is_postponed', 'moves'];

    protected $casts = ['due_on' => 'date', 'done_at' => 'datetime', 'is_postponed' => 'boolean', 'moves' => 'array'];

    protected static function booted(): void
    {
        static::deleting(fn (TodoTask $task) => $task->attachments()->delete());
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function status(): string
    {
        return match (true) {
            $this->done_at !== null => 'done',
            $this->is_postponed => 'postponed',
            default => 'open',
        };
    }

    public function priorityName(): string
    {
        return self::PRIORITIES[$this->priority] ?? $this->priority;
    }

    public function scopeWithStatus(Builder $query, string $status): Builder
    {
        return match ($status) {
            'done' => $query->whereNotNull('done_at'),
            'postponed' => $query->whereNull('done_at')->where('is_postponed', true),
            'open' => $query->whereNull('done_at')->where('is_postponed', false),
            default => $query,
        };
    }

    public function isLate(): bool
    {
        return $this->done_at === null && $this->due_on !== null && $this->due_on->lt(today());
    }
}
