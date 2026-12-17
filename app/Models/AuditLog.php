<?php

namespace App\Models;

use App\Services\AccessService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AuditLog extends Model
{
    protected $fillable = [
        'user_id',
        'acted_by_id',
        'module',
        'record_id',
        'action',
        'old_values',
        'new_values',
        'reason',
        'ip_address',
    ];

    protected $casts = [
        'old_values' => 'array',
        'new_values' => 'array',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function actedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'acted_by_id');
    }

    public static function logChange(
        string $module,
        int $recordId,
        string $action,
        ?array $oldValues = null,
        ?array $newValues = null,
        ?string $reason = null,
        ?int $userId = null
    ): self {
        $access = app(AccessService::class);

        return self::create([
            'user_id' => $userId ?? auth()->id(),
            // Someone else working with this person's records
            'acted_by_id' => $access->owner() !== null ? $access->actor()?->id : null,
            'module' => $module,
            'record_id' => $recordId,
            'action' => $action,
            'old_values' => $oldValues,
            'new_values' => $newValues,
            'reason' => $reason,
            'ip_address' => request()->ip(),
        ]);
    }
}
