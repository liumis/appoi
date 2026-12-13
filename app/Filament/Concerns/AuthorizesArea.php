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

        return PanelAccess::allows(PanelAccess::user(), static::accessArea());
    }
}
