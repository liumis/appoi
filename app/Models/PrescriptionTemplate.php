<?php

namespace App\Models;

use App\Models\Concerns\HasSingleDefault;
use Illuminate\Database\Eloquent\Model;

class PrescriptionTemplate extends Model
{
    use HasSingleDefault;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'type',
        'name',
        'substance',
        'strength',
        'form',
        'making',
        'dosage',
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
