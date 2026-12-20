<?php

namespace App\Models;

use App\Models\Concerns\UsableCategory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ActivityCategory extends Model
{
    use UsableCategory;

    /** The entries that use these categories */
    private const USED_IN = [Activity::class];

    protected $fillable = ['user_id', 'name', 'icon', 'color'];

    public function activities(): HasMany
    {
        return $this->hasMany(Activity::class, 'category_id');
    }
}
