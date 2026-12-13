<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PriceItem extends Model
{
    /**
     * @var list<string>
     */
    protected $fillable = [
        'category',
        'name',
        'price_from',
        'price_to',
        'default_price',
        'category_position',
        'position',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'price_from' => 'decimal:2',
            'price_to' => 'decimal:2',
            'default_price' => 'decimal:2',
        ];
    }

    public static function categoryPosition(string $category): int
    {
        $existing = static::query()->where('category', $category)->value('category_position');

        if (filled($existing)) {
            return (int) $existing;
        }

        return ((int) static::query()->max('category_position')) + 1;
    }
}
