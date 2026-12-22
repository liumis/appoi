<?php

namespace App\Filament\Concerns;

use App\Models\CompanySetting;
use App\Support\PanelAccess;

trait AuthorizesArea
{
    abstract protected static function accessArea(): string;

    protected static function requiresEspbi(): bool
    {
        return false;
    }

    public static function canAccess(): bool
    {
        if (static::requiresEspbi() && ! CompanySetting::espbiEnabled()) {
            return false;
        }

        $user = PanelAccess::user();

        if (static::requiresEspbi() && PanelAccess::forcedDoctorId($user) !== null && ! $user?->usesEspbi()) {
            return false;
        }

        return PanelAccess::allows($user, static::accessArea());
    }
}
