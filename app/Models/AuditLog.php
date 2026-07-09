<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AuditLog extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'user_id',
        'action',
        'model_type',
        'model_id',
        'old_values',
        'new_values',
        'ip_address',
        'user_agent',
        'url',
        'method',
        'description',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'old_values' => 'array',
            'new_values' => 'array',
            'created_at' => 'datetime',
        ];
    }

    // ─── Relationships ───────────────────────────────────────────────────────

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    // ─── Static helpers ──────────────────────────────────────────────────────

    /**
     * Short-hand alias for record().
     */
    public static function log(
        string $action,
        ?string $description = null,
        ?User $user = null,
        array $newValues = [],
        array $oldValues = [],
        ?string $modelType = null,
        ?int $modelId = null,
    ): self {
        return self::record(
            action: $action,
            userId: $user?->id,
            description: $description,
            newValues: $newValues,
            oldValues: $oldValues,
            modelType: $modelType,
            modelId: $modelId,
        );
    }

    public static function record(
        string $action,
        ?int $userId = null,
        ?string $description = null,
        array $newValues = [],
        array $oldValues = [],
        ?string $modelType = null,
        ?int $modelId = null,
    ): self {
        return self::create([
            'user_id'     => $userId,
            'action'      => $action,
            'description' => $description,
            'old_values'  => $oldValues ?: null,
            'new_values'  => $newValues ?: null,
            'model_type'  => $modelType,
            'model_id'    => $modelId,
            'ip_address'  => request()?->ip(),
            'user_agent'  => request()?->userAgent(),
            'url'         => request()?->fullUrl(),
            'method'      => request()?->method(),
            'created_at'  => now(),
        ]);
    }
}