<?php

namespace App\Models;

use App\Models\Concerns\HasSingleDefault;
use Illuminate\Database\Eloquent\Model;

class ArrivalTemplate extends Model
{
    use HasSingleDefault;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'help_type',
        'event_class',
        'encounter_type',
        'service_reason',
        'is_default',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_default' => 'boolean',
        ];
    }
}
