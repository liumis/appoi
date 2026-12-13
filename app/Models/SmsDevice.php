<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SmsDevice extends Model
{
    /**
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'device_id',
        'sim',
        'is_default',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'sim' => 'integer',
            'is_default' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (SmsDevice $device): void {
            if (! $device->is_default) {
                return;
            }

            static::query()
                ->where('is_default', true)
                ->when($device->exists, fn ($query) => $query->whereKeyNot($device->getKey()))
                ->update(['is_default' => false]);
        });
    }

    public function target(): string
    {
        $device = trim($this->device_id);

        if ($this->sim === null) {
            return $device;
        }

        return $device.'|'.max(0, $this->sim - 1);
    }

    public function visitTypes(): HasMany
    {
        return $this->hasMany(VisitType::class);
    }
}
