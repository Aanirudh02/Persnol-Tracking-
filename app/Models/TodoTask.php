<?php

namespace App\Models;

use Database\Factories\TodoTaskFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A thing to do: high or low priority, an end date if there is one, done or not done.
 */
class TodoTask extends Model
{
    /** @use HasFactory<TodoTaskFactory> */
    use HasFactory;

    public const PRIORITIES = ['high' => 'High', 'low' => 'Low'];

    protected $fillable = ['user_id', 'title', 'priority', 'due_on', 'done_at'];

    protected $casts = ['due_on' => 'date', 'done_at' => 'datetime'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function isLate(): bool
    {
        return $this->done_at === null && $this->due_on !== null && $this->due_on->lt(today());
    }
}
