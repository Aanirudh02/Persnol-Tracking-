<?php

namespace App\Models;

use App\Services\CloudinaryService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Note extends Model
{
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
        return $this->is_my_day ? 'My Day' : ($this->section?->name ?? 'Normal notes');
    }

    public function imageUrl(): ?string
    {
        return CloudinaryService::url($this->image_path);
    }
}
