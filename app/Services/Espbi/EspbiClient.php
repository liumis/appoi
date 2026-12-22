<?php

declare(strict_types=1);

namespace App\Services\Espbi;

use App\Models\CompanySetting;
use App\Models\User;
use App\Services\ActivityLogger;
use Throwable;

/**
 * OAuth 1.0 RSA-SHA1 klientas ESPBI FHIR sąsajai.
 *
 * GET siunčiamas be kūno. Užklausos parašas nėra dokumento parašas.
 * Numatyta aplinka yra PUB. Gamybinis adresas perduodamas konstruktoriui tik tada, kai rašyti ten leidžiama.
 */
class EspbiClient
{
    public function __construct(
        private readonly string $baseUrl,
        private readonly string $consumerKey,
        private readonly string $departmentId,
        private readonly string $privateKeyPath,
    ) {}

    public static function pub(): self
    {
        return new self(
            'https://ws-pub.esveikata.lt/cxf',
            '144977842',
            '1000141149',
            dirname(__DIR__, 3).'/storage/private/private_20240715.pem',
        );
    }

    public static function fromSettings(?CompanySetting $setting = null): self
    {
        $setting ??= CompanySetting::query()->first();

        if ($setting === null) {
            throw new \RuntimeException('Nustatymai nerasti.');
        }

        $jar = trim((string) $setting->jar);
        $organization = trim((string) $setting->organization_id);

        if ($jar === '' || $organization === '') {
            throw new \RuntimeException('Nustatymuose trūksta JAR kodo arba organizacijos ID.');
        }

        if (trim((string) $setting->private_key) === '' && ! is_file(self::keyPath())) {
            throw new \RuntimeException('Nustatymuose nėra privataus rakto.');
        }

        return new self(
            self::baseUrl((string) $setting->environment),
            $jar,
            self::departmentForEnvironment((string) $setting->environment, $organization),
            self::keyPath(),
        );
    }

    /**
     * PUB ir mokymai naudoja bandomąjį padalinį. Gamyboje lieka išsaugota organizacija.
     */
    public static function departmentForEnvironment(string $environment, string $organization): string
    {
        if (in_array($environment, ['pub', 'training'], true)) {
            return '1000141149';
        }

        return $organization;
    }

    public static function environmentLabel(?string $environment = null): string
    {
        $environment ??= (string) CompanySetting::query()->value('environment');

        return match ($environment) {
            'training' => 'Mokymai',
            'pub' => 'PUB',
            default => 'Gamyba',
        };
    }

    private static function baseUrl(string $environment): string
    {
        return match ($environment) {
            'training' => 'https://ws-mokymai.esveikata.lt/cxf',
            'pub' => 'https://ws-pub.esveikata.lt/cxf',
            default => 'https://ws.esveikata.lt/cxf',
        };
    }

    private static function keyPath(): string
    {
        return dirname(__DIR__, 3).'/storage/private/private_20240715.pem';
    }

    public function departmentId(): string
    {
        return $this->departmentId;
    }

    public function get(string $path, string $requestorId): EspbiResponse
    {
        return $this->request('GET', $path, $requestorId);
    }

    public function post(string $path, string $requestorId, string $body, string $contentType = 'application/atom+xml'): EspbiResponse
    {
        return $this->request('POST', $path, $requestorId, $body, $contentType);
    }

    /**
     * Kelias gali būti santykinis (/Patient) arba jau pilnas adresas.
     * Query reikšmės, kuriose yra dvitaškis, turi būti užkoduotos prieš paduodant kelią.
     */
    public function request(string $method, string $path, string $requestorId, string $body = '', string $contentType = 'application/xml+fhir'): EspbiResponse
    {
        if (! CompanySetting::espbiEnabled()) {
            return new EspbiResponse(0, '', '', 'ESPBI išjungta.');
        }

        $url = str_starts_with($path, 'http') ? $path : rtrim($this->baseUrl, '/').'/'.ltrim($path, '/');
        $key = $this->openKey();
        if ($key === false) {
            return new EspbiResponse(0, '', '', 'Nepavyko nuskaityti rakto');
        }

        openssl_sign($body, $bodySignature, $key, 'RSA-SHA1');
        $oauth = [
            'oauth_body_hash' => base64_encode($bodySignature),
            'oauth_consumer_key' => $this->consumerKey,
            'oauth_signature_method' => 'RSA-SHA1',
            'oauth_timestamp' => (string) time(),
            'oauth_nonce' => (string) (time().random_int(1000, 9999)),
            'oauth_version' => '1.0',
        ];
        openssl_sign($this->baseString($url, $method, $oauth), $signature, $key, 'RSA-SHA1');
        $oauth['oauth_signature'] = base64_encode($signature);
        $authorization = 'Authorization: OAuth '.implode(', ', array_map(
            fn ($name, $value) => rawurlencode((string) $name).'="'.rawurlencode((string) $value).'"',
            array_keys($oauth),
            $oauth,
        ));

        $handle = curl_init($url);
        $options = [
            CURLOPT_HTTPHEADER => [
                $authorization,
                'Content-Type: '.$contentType,
                'requestor_id: '.$requestorId,
                'requestor_department_id: '.$this->departmentId,
            ],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HEADER => true,
            CURLOPT_SSL_VERIFYPEER => 0,
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_CONNECTTIMEOUT => 8,
            CURLOPT_TIMEOUT => 60,
            CURLOPT_IPRESOLVE => CURL_IPRESOLVE_V4,
        ];
        if ($method === 'POST') {
            $options[CURLOPT_POSTFIELDS] = $body;
        }
        curl_setopt_array($handle, $options);
        $raw = curl_exec($handle);
        $code = (int) curl_getinfo($handle, CURLINFO_HTTP_CODE);
        $headerSize = (int) curl_getinfo($handle, CURLINFO_HEADER_SIZE);
        $error = curl_error($handle);
        curl_close($handle);
        $raw = $raw === false ? '' : (string) $raw;
        $response = new EspbiResponse($code, substr($raw, 0, $headerSize), substr($raw, $headerSize), $error);
        $this->audit($method, $path, $response);

        return $response;
    }

    /**
     * Kiekviena ESPBI užklausa palieka pėdsaką. Kūnas ir asmens kodas neįrašomi.
     */
    private function audit(string $method, string $path, EspbiResponse $response): void
    {
        try {
            $entry = app(EspbiLogContext::class)->call($method, $path, $response->code);
            $user = auth()->user();

            ActivityLogger::record(
                action: $entry['action'],
                success: $entry['success'],
                username: $user instanceof User ? $user->email : null,
                userId: $user?->getAuthIdentifier(),
                context: $entry['context'],
            );
        } catch (Throwable) {
            // Žurnalas neturi sustabdyti ESPBI užklausos.
        }
    }

    private function openKey(): \OpenSSLAsymmetricKey|false
    {
        if ($this->privateKeyPath !== '' && is_file($this->privateKeyPath)) {
            $pem = file_get_contents($this->privateKeyPath);
        } else {
            $pem = CompanySetting::query()->value('private_key');
        }

        if (! is_string($pem) || trim($pem) === '') {
            return false;
        }

        return openssl_pkey_get_private($pem);
    }

    /**
     * Query reikšmės paliekamos tokios, kokios jau yra adrese, ir visa parametrų eilutė koduojama vieną kartą.
     */
    private function baseString(string $url, string $method, array $params): string
    {
        $encoded = [];
        foreach ($params as $key => $value) {
            $encoded[rawurlencode((string) $key)] = rawurlencode((string) $value);
        }
        $query = parse_url($url, PHP_URL_QUERY);
        if ($query) {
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
