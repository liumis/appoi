<?php

namespace App\Models;

use App\Models\Concerns\HasSingleDefault;
use Illuminate\Database\Eloquent\Model;

class ReferralTemplate extends Model
{
    use HasSingleDefault;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'type',
        'note',
        'complaint',
        'anamnesis',
        'objective',
        'treatment',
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
