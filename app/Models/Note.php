<?php

namespace App\Models;

use App\Models\Concerns\HasAttachments;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Note extends Model
{
    use HasAttachments;

    /** The notes of no section */
    public const MINE = 'My notes';

    protected $fillable = [
        'user_id',
        'title',
        'content',
        'date',
        'tags',
        'is_pinned',
        'image_path',
        'note_section_id',
        'is_my_day',
    ];

    protected $casts = [
        'date' => 'date',
        'is_pinned' => 'boolean',
        'is_my_day' => 'boolean',
    ];

    protected static function booted(): void
    {
        static::deleting(fn (Note $note) => $note->attachments()->delete());
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function section(): BelongsTo
    {
        return $this->belongsTo(NoteSection::class, 'note_section_id');
    }

    public function sectionName(): string
    {
        return $this->is_my_day ? 'My Day' : ($this->section?->name ?? self::MINE);
    }

    /**
     * The one photo a note could have before; more photos are attachments.
     */
    public function legacyImageColumn(): string
    {
        return 'image_path';
    }

    /**
     * The tab of the Notes page this note is in.
     */
    public function tab(): string
    {
        return $this->is_my_day ? 'day' : (string) ($this->note_section_id ?? 'normal');
    }
}
