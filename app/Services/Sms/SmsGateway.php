<?php

namespace App\Services\Sms;

use App\Models\CompanySetting;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class SmsGateway
{
    public function enabled(): bool
    {
        return CompanySetting::smsEnabled() && filled(CompanySetting::smsGatewayKey());
    }

    public function send(string $phone, string $message, string $device): string
    {
        $response = $this->post('/services/send.php', [
            'number' => $phone,
            'message' => $message,
            'devices' => $device,
            'type' => 'sms',
            'prioritize' => 0,
        ]);

        $id = $response['messages'][0]['groupID'] ?? $response['messages'][0]['id'] ?? null;

        if (blank($id)) {
            throw new RuntimeException('SMS vartai negrąžino žinutės kodo.');
        }

        return (string) $id;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function received(string $deviceId, ?int $simSlot, int $since): array
    {
        $response = $this->post('/services/read-messages.php', [
            'status' => 'Received',
            'deviceID' => $deviceId,
            'simSlot' => $simSlot,
            'startTimestamp' => $since,
        ]);

        return array_values($response['messages'] ?? []);
    }

    /**
     * @param  array<string, mixed>  $fields
     * @return array<string, mixed>
     */
    private function post(string $path, array $fields): array
    {
        if (! $this->enabled()) {
            throw new RuntimeException('SMS siuntimas išjungtas.');
        }

        try {
            $response = Http::asForm()
                ->timeout(20)
                ->post($this->url($path), [
                    ...$fields,
                    'key' => CompanySetting::smsGatewayKey(),
                ])
                ->throw();
        } catch (RequestException) {
            throw new RuntimeException('SMS vartai nepriėmė užklausos.');
        }

        return $response->json() ?? [];
    }

    private function url(string $path): string
    {
        return rtrim((string) config('sms.url'), '/').$path;
    }
}
