<?php

namespace App\Models;

use App\Models\Concerns\UsableCategory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class MistakeCategory extends Model
{
    use UsableCategory;

    /** The entries that use these categories */
    private const USED_IN = [Mistake::class, Lesson::class];

    protected $fillable = ['user_id', 'name', 'color'];

    public function mistakes(): HasMany
    {
        return $this->hasMany(Mistake::class, 'category_id');
    }
}
