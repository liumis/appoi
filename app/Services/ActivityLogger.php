<?php

namespace App\Services;

use App\Models\Log;
use App\Support\Impersonation;

class ActivityLogger
{
    /**
     * @param  array<string, mixed>|null  $context
     */
    public static function record(
        string $action,
        bool $success,
        ?string $username = null,
        int|string|null $userId = null,
        ?array $context = null,
    ): void {
        $impersonator = Impersonation::impersonator();

        if ($impersonator && ! isset($context['impersonator'])) {
            $context = [...($context ?? []), 'impersonator' => $impersonator->username];
        }

        Log::query()->create([
            'user_id' => $userId,
            'username' => filled($username) ? $username : null,
            'action' => $action,
            'success' => $success,
            'ip' => request()->ip(),
            'user_agent' => request()->userAgent(),
            'context' => $context,
        ]);
    }
}
