<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Diagnosis extends Model
{
    /**
     * @var list<string>
     */
    protected $fillable = [
        'code',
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
        static::updating(function (Diagnosis $diagnosis): void {
            if ($diagnosis->isDirty('code')) {
                $diagnosis->code = $diagnosis->getOriginal('code');
            }

            if ($diagnosis->isDirty('name')) {
                $diagnosis->name_edited = true;
            }
        });
    }
}
