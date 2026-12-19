<?php

namespace App\Models;

use Database\Factories\NoteSectionFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A person's own tab in Notes. My Day (notes.is_my_day) and Normal notes (no section) are always there.
 */
class NoteSection extends Model
{
    /** @use HasFactory<NoteSectionFactory> */
    use HasFactory;

    /** What everybody starts with */
    public const STARTING = ['Lessons', 'Ideas'];

    protected $fillable = ['user_id', 'name'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function notes(): HasMany
    {
        return $this->hasMany(Note::class);
    }
}
