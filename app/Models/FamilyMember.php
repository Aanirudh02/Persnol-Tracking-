<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class FamilyMember extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'user_id',
        'name',
        'relationship',
        'details',
        'phone',
        'opening_balance',
        'opening_as_of',
        'add_to_income',
        'add_to_expense',
    ];

    protected $casts = [
        'opening_balance' => 'decimal:2',
        'opening_as_of' => 'date',
        'add_to_income' => 'boolean',
        'add_to_expense' => 'boolean',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function corrections(): HasMany
    {
        return $this->hasMany(FamilyCorrection::class);
    }
}
