<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CompanySetting extends Model
{
    /**
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'jar',
        'organization_id',
        'ipr_reception_id',
        'specialty_codes',
        'environment',
        'espbi_enabled',
        'sms_enabled',
        'sms_gateway_key',
        'private_key',
        'mail_from_address',
        'mail_from_name',
        'resend_api_key',
    ];

    /**
     * @var list<string>
     */
    protected $hidden = [
        'private_key',
        'resend_api_key',
        'sms_gateway_key',
    ];

    /**
     * @var array<string, string>
     */
    protected $casts = [
        'espbi_enabled' => 'boolean',
        'sms_enabled' => 'boolean',
        'sms_gateway_key' => 'encrypted',
    ];

    /**
     * @var array<string, bool>
     */
    private static array $enabledCache = [];

    protected static function booted(): void
    {
        static::saved(function (): void {
            static::$enabledCache = [];
        });
    }

    public static function espbiEnabled(): bool
    {
        if (array_key_exists('value', static::$enabledCache)) {
            return static::$enabledCache['value'];
        }

        $enabled = static::query()->value('espbi_enabled');

        return static::$enabledCache['value'] = $enabled === null ? true : (bool) $enabled;
    }

    /**
     * SMS stays off until an administrator turns it on.
     */
    public static function smsEnabled(): bool
    {
        if (array_key_exists('sms', static::$enabledCache)) {
            return static::$enabledCache['sms'];
        }

        return static::$enabledCache['sms'] = (bool) static::query()->value('sms_enabled');
    }

    /**
     * The key saved in the settings page wins, SMS_GATEWAY_KEY is the fallback.
     */
    public static function smsGatewayKey(): ?string
    {
        $key = static::query()->first()?->sms_gateway_key;

        return filled($key) ? $key : (config('sms.key') ?: null);
    }

    public static function hasSavedSmsGatewayKey(): bool
    {
        return filled(static::query()->first()?->sms_gateway_key);
    }
}
