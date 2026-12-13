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
    ];

    /**
     * @var array<string, string>
     */
    protected $casts = [
        'espbi_enabled' => 'boolean',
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
}
