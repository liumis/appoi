<?php

namespace App\Services\Espbi;

use App\Models\CatalogItem;
use App\Models\CompanySetting;
use App\Models\Diagnosis;
use App\Models\Prescription;
use Illuminate\Database\Eloquent\Model;
use RuntimeException;

class CatalogSync
{
    public function __construct(private readonly ClassifierClient $client) {}

    /**
     * @return array{created: int, updated: int}
     */
    public function diagnoses(): array
    {
        return $this->sync(Diagnosis::class, 'code', $this->client->fetch(ClassifierClient::DIAGNOSES));
    }

    /**
     * @return array{created: int, updated: int}
     */
    public function prescriptions(): array
    {
        return $this->sync(Prescription::class, 'external_id', $this->client->fetch(ClassifierClient::PRESCRIPTIONS));
    }

    /**
     * @return array{created: int, updated: int}
     */
    public function catalog(string $catalog): array
    {
        $classifier = match ($catalog) {
            CatalogItem::HELP_TYPE => ClassifierClient::HELP_TYPES,
            CatalogItem::ARRIVAL_EVENT => ClassifierClient::ARRIVAL_EVENTS,
            CatalogItem::ARRIVAL_TYPE => ClassifierClient::ARRIVAL_TYPES,
            CatalogItem::SERVICE_METHOD => ClassifierClient::SERVICE_METHODS,
            CatalogItem::DIAGNOSIS_TYPE => ClassifierClient::DIAGNOSIS_TYPES,
            CatalogItem::DIAGNOSIS_STATUS => ClassifierClient::DIAGNOSIS_STATUSES,
            CatalogItem::DIAGNOSIS_VERIFICATION => ClassifierClient::DIAGNOSIS_VERIFICATIONS,
            CatalogItem::DIAGNOSIS_SEVERITY => ClassifierClient::DIAGNOSIS_SEVERITIES,
            CatalogItem::REFERRAL_TYPE => ClassifierClient::REFERRAL_TYPES,
            CatalogItem::PRESCRIPTION_TYPE => ClassifierClient::PRESCRIPTION_TYPES,
            default => throw new RuntimeException('Nežinomas klasifikatorius.'),
        };

        $prefixes = $catalog === CatalogItem::REFERRAL_TYPE ? $this->specialtyCodes() : null;

        $rows = $this->client->fetch($classifier);

        if ($prefixes !== null) {
            $rows = $this->referralTypes($rows, $prefixes);
        }

        if ($catalog === CatalogItem::PRESCRIPTION_TYPE && ! array_key_exists('kp', $rows)) {
            // The EREC01 form uses kp, and medication-prescription-type does not return it.
            $rows['kp'] = 'Kitas produktas';
        }

        return $this->sync(CatalogItem::class, 'code', $rows, ['catalog' => $catalog]);
    }

    /**
     * qualification-code is the full profession list. Keep the branches chosen in company settings.
     *
     * @param  array<string, string>  $rows
     * @param  list<string>  $prefixes
     * @return array<string, string>
     */
    private function referralTypes(array $rows, array $prefixes): array
    {
        $codes = array_map('strval', array_keys($rows));
        $kept = [];

        foreach ($rows as $code => $name) {
            $code = (string) $code;

            foreach ($prefixes as $prefix) {
                if (! str_starts_with($code, $prefix)) {
                    continue;
                }

                foreach ($codes as $other) {
                    if ($other !== $code && str_starts_with($other, $code)) {
                        continue 2;
                    }
                }

                $kept[$code] = $name;
                break;
            }
        }

        return $kept;
    }

    /**
     * @return list<string>
     */
    private function specialtyCodes(): array
    {
        $raw = trim((string) CompanySetting::query()->value('specialty_codes'));

        if ($raw === '') {
            throw new RuntimeException('Nustatymuose nėra specialybės kodo.');
        }

        $codes = [];

        foreach (preg_split('/[\s,;]+/', $raw) ?: [] as $part) {
            if (preg_match('/^\d+$/', $part) === 1) {
                $codes[] = $part;
            }
        }

        $codes = array_values(array_unique($codes));

        if ($codes === []) {
            throw new RuntimeException('Specialybės kodas turi būti LPK skaičius, pavyzdžiui 2261.');
        }

        return $codes;
    }

    /**
     * @param  class-string<Model>  $model
     * @param  array<string, string>  $incoming
     * @param  array<string, string>  $scope
     * @return array{created: int, updated: int}
     */
    private function sync(string $model, string $key, array $incoming, array $scope = []): array
    {
        $existing = [];

        foreach ($model::query()->where($scope)->get([$key, 'name', 'name_edited']) as $row) {
            $existing[(string) $row->{$key}] = $row;
        }

        $created = 0;
        $updated = 0;
        $inserts = [];
        $now = now()->format('Y-m-d H:i:s');

        foreach ($incoming as $id => $name) {
            $id = (string) $id;
            $current = $existing[$id] ?? null;

            if ($current === null) {
                $inserts[] = [
                    ...$scope,
                    $key => $id,
                    'name' => $name,
                    'name_edited' => false,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
                $created++;

                continue;
            }

            if ($current->name_edited || $current->name === $name) {
                continue;
            }

            $model::query()->where($scope)->where($key, $id)->update([
                'name' => $name,
                'updated_at' => $now,
            ]);
            $updated++;
        }

        foreach (array_chunk($inserts, 500) as $chunk) {
            $model::query()->insert($chunk);
        }

        return ['created' => $created, 'updated' => $updated];
    }
}
