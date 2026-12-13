<?php

namespace App\Models;

use App\Models\Concerns\HasSingleDefault;
use Illuminate\Database\Eloquent\Model;

class DiagnosisTemplate extends Model
{
    use HasSingleDefault;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'code',
        'type',
        'status',
        'verification',
        'severity',
        'notes',
        'circumstances',
        'complaint',
        'anamnesis',
        'objective',
        'treatment',
        'recommendations',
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
