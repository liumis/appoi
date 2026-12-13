<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class VisitType extends Model
{
    /**
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'color',
        'default_time',
        'non_functional',
        'sms_enabled',
        'sms_device_id',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'default_time' => 'integer',
            'non_functional' => 'boolean',
            'sms_enabled' => 'boolean',
        ];
    }

    public function smsDevice(): BelongsTo
    {
        return $this->belongsTo(SmsDevice::class);
    }

    public function visits(): HasMany
    {
        return $this->hasMany(Visit::class);
    }
}
