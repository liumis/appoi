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
        'calendar_slot_minutes',
        'private_key',
        'private_key_saved_at',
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
        'calendar_slot_minutes' => 'integer',
        'private_key_saved_at' => 'datetime',
    ];

    public const CALENDAR_SLOT_OPTIONS = [10, 15, 20, 30, 60];

    public const DEFAULT_CALENDAR_SLOT_MINUTES = 15;

    /**
     * @var array<string, bool>
     */
    private static array $enabledCache = [];

    protected static function booted(): void
    {
        static::saved(function (): void {
            static::flush();
        });
    }

    public static function flush(): void
    {
        static::$enabledCache = [];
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

    public static function calendarSlotMinutes(): int
    {
        $minutes = (int) static::query()->value('calendar_slot_minutes');

        return in_array($minutes, static::CALENDAR_SLOT_OPTIONS, true) ? $minutes : static::DEFAULT_CALENDAR_SLOT_MINUTES;
    }

    public static function hasSavedSmsGatewayKey(): bool
    {
        return filled(static::query()->first()?->sms_gateway_key);
    }

    public static function hasSavedPrivateKey(): bool
    {
        return filled(static::query()->value('private_key'));
    }

    public static function savedPrivateKeyLabel(): ?string
    {
        $setting = static::query()->first();

        if ($setting === null || blank($setting->private_key)) {
            return null;
        }

        if ($setting->private_key_saved_at === null) {
            return 'Raktas išsaugotas';
        }

        return 'Raktas įkeltas '.$setting->private_key_saved_at->timezone(config('app.timezone'))->format('Y-m-d H:i');
    }
}
