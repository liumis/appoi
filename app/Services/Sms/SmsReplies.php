<?php

namespace App\Services\Sms;

use App\Enums\CustomerInformed;
use App\Models\SmsMessage;
use Illuminate\Support\Carbon;

class SmsReplies
{
    public function __construct(private readonly SmsGateway $gateway) {}

    /**
     * @return array{confirmed: int, declined: int, other: int, enabled: bool}
     */
    public function check(): array
    {
        if (! $this->gateway->enabled()) {
            return ['confirmed' => 0, 'declined' => 0, 'other' => 0, 'enabled' => false];
        }

        $pending = SmsMessage::query()
            ->with('visit')
            ->whereNull('replied_at')
            ->whereNotNull('gateway_id')
            ->where('sent_at', '>=', now()->subDays(3))
            ->orderBy('sent_at')
            ->get();

        $confirmed = 0;
        $declined = 0;
        $other = 0;

        foreach ($pending->groupBy('device') as $device => $messages) {
            [$deviceId, $simSlot] = $this->device((string) $device);
            $since = $messages->min('sent_at');

            if ($deviceId === '' || ! $since instanceof Carbon) {
                continue;
            }

            $received = $this->gateway->received($deviceId, $simSlot, $since->getTimestamp());

            foreach ($messages as $message) {
                $reply = $this->match($message, $received);

                if ($reply === null) {
                    continue;
                }

                $message->update([
                    'reply' => $reply,
                    'replied_at' => now(),
                ]);

                $answer = mb_strtolower(str_replace(' ', '', $reply));

                if ($answer === 'taip' && $message->visit) {
                    $message->visit->update(['customer_informed' => CustomerInformed::Confirmed]);
                    $confirmed++;
                } elseif ($answer === 'ne') {
                    $declined++;
                } else {
                    $other++;
                }
            }
        }

        return ['confirmed' => $confirmed, 'declined' => $declined, 'other' => $other, 'enabled' => true];
    }

    /**
     * @param  list<array<string, mixed>>  $received
     */
    private function match(SmsMessage $message, array $received): ?string
    {
        $sentAt = $message->sent_at?->getTimestamp() ?? 0;
        $best = null;
        $bestAt = null;

        foreach ($received as $item) {
            $at = isset($item['sentDate']) ? strtotime((string) $item['sentDate']) : false;

            if ($at === false || $at <= $sentAt || ! $this->samePhone((string) ($item['number'] ?? ''), $message->phone)) {
                continue;
            }

            if ($bestAt !== null && $at >= $bestAt) {
                continue;
            }

            $bestAt = $at;
            $best = (string) ($item['message'] ?? '');
        }

        return $best;
    }

    /**
     * @return array{0: string, 1: int|null}
     */
    private function device(string $target): array
    {
        $parts = explode('|', $target, 2);

        return [$parts[0], isset($parts[1]) && $parts[1] !== '' ? (int) $parts[1] : null];
    }

    private function samePhone(string $left, string $right): bool
    {
        $left = preg_replace('/\D+/', '', $left) ?? '';
        $right = preg_replace('/\D+/', '', $right) ?? '';

        if ($left === '' || $right === '') {
            return false;
        }

        return $left === $right || str_ends_with($left, $right) || str_ends_with($right, $left);
    }
}
