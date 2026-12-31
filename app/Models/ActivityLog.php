<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One line of the firm's activity log: who did what, and when.
 */
#[Fillable(['user_id', 'who', 'type', 'action', 'detail', 'ip_address'])]
class ActivityLog extends Model
{
    public const UPDATED_AT = null;

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Without a user the line is filed under "Unknown", for example a sign-in that failed.
     */
    public static function record(string $type, string $action, string $detail = '', ?User $user = null): self
    {
        return static::create([
            'user_id' => $user?->id,
            'who' => $user?->name ?? 'Unknown',
            'type' => $type,
            'action' => $action,
            'detail' => $detail,
            'ip_address' => request()->ip(),
        ]);
    }
}
