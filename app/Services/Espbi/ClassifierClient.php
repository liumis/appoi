<?php

namespace App\Services\Espbi;

use App\Models\CompanySetting;
use App\Models\Log;
use App\Models\User;
use App\Services\ActivityLogger;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Throwable;

class ClassifierClient
{
    public const DIAGNOSES = 'tlk-10-am';

    public const PRESCRIPTIONS = 'medication';

    public const HELP_TYPES = 'encounter-service-type';

    public const ARRIVAL_EVENTS = 'encounter-class';

    public const ARRIVAL_TYPES = 'encounter-type';

    public const SERVICE_METHODS = 'encounter-reason';

    public const DIAGNOSIS_TYPES = 'condition-diagnosis-type';

    public const DIAGNOSIS_STATUSES = 'condition-clinical-status';

    public const DIAGNOSIS_VERIFICATIONS = 'condition-verification-status';

    public const DIAGNOSIS_SEVERITIES = 'condition-severity';

    public const REFERRAL_TYPES = 'qualification-code';

    public const PRESCRIPTION_TYPES = 'medication-prescription-type';

    /**
     * @return array<string, string>
     */
    public function fetch(string $classifier): array
    {
        return $this->exchange($classifier, 'GET', function () use ($classifier): array {
            $setting = CompanySetting::query()->first();

            if ($setting === null || trim((string) $setting->private_key) === '') {
                throw new RuntimeException('Nustatymuose nėra privataus rakto.');
            }

            if (trim((string) $setting->jar) === '' || trim((string) $setting->organization_id) === '') {
                throw new RuntimeException('Nustatymuose trūksta JAR kodo arba organizacijos ID.');
            }

            $url = $this->baseUrl((string) $setting->environment).'/cxf/Classifiers/'.$classifier;
            $data = $this->request($setting, $url);

            return $classifier === self::DIAGNOSES
                ? $this->diagnosisEntries($data)
                : $this->entries($data);
        });
    }

    /**
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    private function exchange(string $classifier, string $method, callable $callback): mixed
    {
        try {
            $result = $callback();
        } catch (Throwable $exception) {
            $this->log($classifier, $method, false);

            throw $exception;
        }

        $this->log($classifier, $method, true);

        return $result;
    }

    private function log(string $classifier, string $method, bool $success): void
    {
        $user = auth()->user();
        $direction = strtoupper($method) === 'GET' ? 'get' : 'send';

        ActivityLogger::record(
            action: match (true) {
                $classifier === self::DIAGNOSES && $direction === 'get' => Log::ACTION_ESVEIKATA_DIAGNOSES_GET,
                $classifier === self::PRESCRIPTIONS && $direction === 'get' => Log::ACTION_ESVEIKATA_PRESCRIPTIONS_GET,
                $classifier === self::HELP_TYPES && $direction === 'get' => Log::ACTION_ESVEIKATA_HELP_TYPES_GET,
                $classifier === self::ARRIVAL_EVENTS && $direction === 'get' => Log::ACTION_ESVEIKATA_ARRIVAL_EVENTS_GET,
                $classifier === self::ARRIVAL_TYPES && $direction === 'get' => Log::ACTION_ESVEIKATA_ARRIVAL_TYPES_GET,
                $classifier === self::SERVICE_METHODS && $direction === 'get' => Log::ACTION_ESVEIKATA_SERVICE_METHODS_GET,
                $classifier === self::DIAGNOSIS_TYPES && $direction === 'get' => Log::ACTION_ESVEIKATA_DIAGNOSIS_TYPES_GET,
                $classifier === self::DIAGNOSIS_STATUSES && $direction === 'get' => Log::ACTION_ESVEIKATA_DIAGNOSIS_STATUSES_GET,
                $classifier === self::DIAGNOSIS_VERIFICATIONS && $direction === 'get' => Log::ACTION_ESVEIKATA_DIAGNOSIS_VERIFICATIONS_GET,
                $classifier === self::DIAGNOSIS_SEVERITIES && $direction === 'get' => Log::ACTION_ESVEIKATA_DIAGNOSIS_SEVERITIES_GET,
                $classifier === self::REFERRAL_TYPES && $direction === 'get' => Log::ACTION_ESVEIKATA_REFERRAL_TYPES_GET,
                $classifier === self::PRESCRIPTION_TYPES && $direction === 'get' => Log::ACTION_ESVEIKATA_PRESCRIPTION_TYPES_GET,
                default => 'esveikata_'.$direction.'_'.$classifier,
            },
            success: $success,
            username: $user instanceof User ? $user->email : null,
            userId: $user?->getAuthIdentifier(),
        );
    }

    private function baseUrl(string $environment): string
    {
        return match ($environment) {
            'training' => 'https://ws-mokymai.esveikata.lt',
            'pub' => 'https://ws-pub.esveikata.lt',
            default => 'https://ws.esveikata.lt',
        };
    }

    /**
     * @return array<string, mixed>
     */
    private function request(CompanySetting $setting, string $url): array
    {
        $key = openssl_pkey_get_private((string) $setting->private_key);

        if ($key === false) {
            throw new RuntimeException('Privataus rakto nepavyko nuskaityti.');
        }

        openssl_sign('', $bodySignature, $key, 'RSA-SHA1');
        $oauth = [
            'oauth_body_hash' => base64_encode($bodySignature),
            'oauth_consumer_key' => $setting->jar,
            'oauth_signature_method' => 'RSA-SHA1',
            'oauth_timestamp' => (string) time(),
            'oauth_nonce' => (string) (time().random_int(1000, 9999)),
            'oauth_version' => '1.0',
        ];
        openssl_sign($this->baseString($url, 'GET', $oauth), $signature, $key, 'RSA-SHA1');
        $oauth['oauth_signature'] = base64_encode($signature);

        $response = Http::withHeaders([
            'Authorization' => 'OAuth '.implode(', ', array_map(
                fn (string $name, string $value): string => rawurlencode($name).'="'.rawurlencode($value).'"',
                array_keys($oauth),
                $oauth,
            )),
            'Content-Type' => 'application/json',
            'requestor_department_id' => $setting->organization_id,
        ])->timeout(120)->get($url);

        if (in_array($response->status(), [401, 403], true)) {
            throw new RuntimeException('ESPBI nepriėmė prisijungimo. Patikrinkite raktą ir JAR kodą.');
        }

        if (! $response->successful()) {
            throw new RuntimeException('ESPBI neatsakė ('.$response->status().').');
        }

        $data = $response->json();

        if (! is_array($data)) {
            throw new RuntimeException('ESPBI atsakymas nėra JSON.');
        }

        return $data;
    }

    /**
     * TLK-10-AM is a tree of 22 chapters. Dental codes live in section K00-K14.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, string>
     */
    private function diagnosisEntries(array $data): array
    {
        $items = $data['items'] ?? null;
        $nested = is_array($items) && isset($items[0]['TLK-10-AM_SEKCIJU_IRASAI']);

        if (! $nested) {
            return array_filter(
                $this->entries($data),
                fn (string $name, string $code): bool => $this->isDentalCode($code),
                ARRAY_FILTER_USE_BOTH,
            );
        }

        $rows = [];

        foreach ($items as $chapter) {
            if (! is_array($chapter)) {
                continue;
            }

            foreach ($chapter['TLK-10-AM_SEKCIJU_IRASAI'] ?? [] as $section) {
                if (! is_array($section) || ! str_contains((string) ($section['SUBTITLE'] ?? ''), 'K00-K14')) {
                    continue;
                }

                foreach ($section['TLK-10-AM_SKIRTINGU_LYGIU_KODU_IRASAI'] ?? [] as $item) {
                    if (! is_array($item) || (string) ($item['IS_DELETED'] ?? '') === '1') {
                        continue;
                    }

                    $code = trim((string) ($item['CODE'] ?? ''));
                    $name = trim((string) ($item['TITLE'] ?? ''));

                    if (! $this->isDentalCode($code) || $name === '') {
                        continue;
                    }

                    $rows[$code] = mb_substr($name, 0, 2000);
                }
            }
        }

        if ($rows === []) {
            throw new RuntimeException('ESPBI atsakyme nėra odontologinių TLK kodų.');
        }

        return $rows;
    }

    private function isDentalCode(string $code): bool
    {
        return preg_match('/^K(?:0\d|1[0-4])(?:\.\d+)?$/', $code) === 1;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, string>
     */
    private function entries(array $data): array
    {
        $items = $data['items'] ?? $data['data'] ?? null;

        if ($items === null && array_is_list($data)) {
            $items = $data;
        }

        if (! is_array($items)) {
            throw new RuntimeException('ESPBI atsakyme nėra klasifikatoriaus įrašų.');
        }

        $rows = [];

        foreach ($items as $item) {
            if (! is_array($item)) {
                continue;
            }

            $id = $this->value($item, ['DISPLAY_CODE', 'CODE', 'code', 'Kodas_LPK_2012', 'ID', 'id']);
            $name = $this->value($item, ['DISPLAY_NAME', 'TITLE', 'title', 'PAVADINIMAS', 'Pavadinimas_LPK_2012', 'name', 'NAME']);

            if ($id === null) {
                continue;
            }

            $rows[$id] = mb_substr($name ?? $id, 0, 2000);
        }

        if ($items !== [] && $rows === []) {
            throw new RuntimeException('ESPBI atsakyme nerasta ID ir pavadinimų.');
        }

        return $rows;
    }

    /**
     * @param  array<string, mixed>  $item
     * @param  list<string>  $keys
     */
    private function value(array $item, array $keys): ?string
    {
        foreach ($keys as $key) {
            if (! array_key_exists($key, $item) || ! is_scalar($item[$key])) {
                continue;
            }

            $value = trim((string) $item[$key]);

            if ($value !== '') {
                return $value;
            }
        }

        return null;
    }

    /**
     * @param  array<string, string>  $params
     */
    private function baseString(string $url, string $method, array $params): string
    {
        $encoded = [];

        foreach ($params as $key => $value) {
            $encoded[rawurlencode($key)] = rawurlencode($value);
        }

        $query = parse_url($url, PHP_URL_QUERY);

        if (is_string($query) && $query !== '') {
            foreach (explode('&', $query) as $part) {
                if (! str_contains($part, '=')) {
                    continue;
                }

                [$name, $value] = explode('=', $part, 2);
                $encoded[$name] = $value;
            }
        }

        ksort($encoded);
        $pairs = [];

        foreach ($encoded as $key => $value) {
            $pairs[] = $key.'='.$value;
        }

        $uri = parse_url($url, PHP_URL_SCHEME).'://'.parse_url($url, PHP_URL_HOST).parse_url($url, PHP_URL_PATH);

        return $method.'&'.rawurlencode($uri).'&'.rawurlencode(implode('&', $pairs));
    }
}
