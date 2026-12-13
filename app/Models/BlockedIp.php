<?php

namespace App\Models;

use App\Services\ActivityLogger;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BlockedIp extends Model
{
    /**
     * @var list<string>
     */
    protected $fillable = [
        'ip',
        'reason',
        'user_id',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public static function contains(?string $ip): bool
    {
        $canonical = User::canonicalIp($ip);

        if ($canonical === null) {
            return false;
        }

        return static::query()->where('ip', $canonical)->exists();
    }

    public static function block(string $ip, string $reason, ?int $userId = null): self
    {
        $canonical = User::canonicalIp($ip) ?? $ip;

        $row = static::query()->firstOrCreate(
            ['ip' => $canonical],
            ['reason' => $reason, 'user_id' => $userId],
        );

        if ($row->wasRecentlyCreated) {
            ActivityLogger::record(
                action: Log::ACTION_IP_BLOCKED,
                success: true,
                userId: $userId,
                context: ['ip' => $canonical, 'reason' => $reason],
            );
        }

        return $row;
    }
}
