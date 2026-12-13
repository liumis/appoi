<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Prescription extends Model
{
    /**
     * @var list<string>
     */
    protected $fillable = [
        'external_id',
        'name',
        'name_edited',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'name_edited' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::updating(function (Prescription $prescription): void {
            if ($prescription->isDirty('external_id')) {
                $prescription->external_id = $prescription->getOriginal('external_id');
            }

            if ($prescription->isDirty('name')) {
                $prescription->name_edited = true;
            }
        });
    }
}
