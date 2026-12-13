<?php

namespace App\Models;

use App\Models\Concerns\HasSingleDefault;
use Illuminate\Database\Eloquent\Model;

class VisitDescription extends Model
{
    use HasSingleDefault;

    /**
     * The same fields as the visit description, in the same order.
     *
     * @var array<string, string>
     */
    public const FIELDS = [
        'complaint' => 'Nusiskundimai',
        'anamnesis' => 'Anamnezė',
        'objective' => 'Būklės įvertinimas',
        'plan' => 'Tyrimų ir konsultacijų planas',
        'tests' => 'Atliktų tyrimų aprašymas',
        'treatment' => 'Taikytas gydymas',
        'recommendations' => 'Rekomendacijos',
        'remarks' => 'Pastabos',
    ];

    /**
     * @var list<string>
     */
    public const REQUIRED_ON_DOCUMENT = [
        'complaint',
        'anamnesis',
        'objective',
        'treatment',
        'recommendations',
    ];

    /**
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'complaint',
        'anamnesis',
        'objective',
        'plan',
        'tests',
        'treatment',
        'recommendations',
        'remarks',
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
