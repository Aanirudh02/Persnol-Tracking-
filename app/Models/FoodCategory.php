<?php

namespace App\Models;

use App\Models\Concerns\UsableCategory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class FoodCategory extends Model
{
    use UsableCategory;

    /** The entries that use these categories */
    private const USED_IN = [FoodEntry::class];

    protected $fillable = ['user_id', 'name', 'icon', 'color'];

    public function foodEntries(): HasMany
    {
        return $this->hasMany(FoodEntry::class, 'category_id');
    }
}
