<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CatalogItem extends Model
{
    public const HELP_TYPE = 'help_type';

    public const ARRIVAL_EVENT = 'arrival_event';

    public const ARRIVAL_TYPE = 'arrival_type';

    public const SERVICE_METHOD = 'service_method';

    public const DIAGNOSIS_TYPE = 'diagnosis_type';

    public const DIAGNOSIS_STATUS = 'diagnosis_status';

    public const DIAGNOSIS_VERIFICATION = 'diagnosis_verification';

    public const DIAGNOSIS_SEVERITY = 'diagnosis_severity';

    public const REFERRAL_TYPE = 'referral_type';

    public const PRESCRIPTION_TYPE = 'prescription_type';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'catalog',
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
        static::updating(function (CatalogItem $item): void {
            if ($item->isDirty('code')) {
                $item->code = $item->getOriginal('code');
            }

            if ($item->isDirty('name')) {
                $item->name_edited = true;
            }
        });
    }
}
