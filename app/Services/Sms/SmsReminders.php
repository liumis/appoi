<?php

namespace App\Services\Sms;

use App\Enums\CustomerInformed;
use App\Models\SmsDevice;
use App\Models\SmsMessage;
use App\Models\SmsTemplate;
use App\Models\Visit;
use Illuminate\Support\Carbon;
use Throwable;

class SmsReminders
{
    public function __construct(private readonly SmsGateway $gateway) {}

    /**
     * @return array{sent: int, skipped: int, failed: int, enabled: bool}
     */
    public function send(?string $day = null): array
    {
        if (! $this->gateway->enabled()) {
            return ['sent' => 0, 'skipped' => 0, 'failed' => 0, 'enabled' => false];
        }

        [$start, $end] = $this->window($day);
        $template = SmsTemplate::query()->where('is_reminder', true)->first();
        $body = $template->body ?? SmsText::DEFAULT;
        $sent = 0;
        $skipped = 0;
        $failed = 0;

        Visit::query()
            ->with(['customer', 'doctor', 'visitType.smsDevice'])
            ->whereBetween('visit_starts', [$start, $end])
            ->whereNull('customer_informed')
            ->whereHas('customer', function ($query): void {
                $query->where('accept_sms', true)
                    ->whereNotNull('phone')
                    ->where('phone', '!=', '');
            })
            ->orderBy('visit_starts')
            ->each(function (Visit $visit) use ($template, $body, &$sent, &$skipped, &$failed): void {
                if ($visit->visitType && ! $visit->visitType->sms_enabled) {
                    $skipped++;

                    return;
                }

                $phone = trim((string) $visit->customer?->phone);

                if (strlen(preg_replace('/\D+/', '', $phone) ?? '') < 8) {
                    $skipped++;

                    return;
                }

                $device = $visit->visitType?->smsDevice
                    ?? SmsDevice::query()->where('is_default', true)->first();

                if (! $device) {
                    $skipped++;

                    return;
                }

                $text = SmsText::render($body, $visit);

                try {
                    $gatewayId = $this->gateway->send($phone, $text, $device->target());
                } catch (Throwable) {
                    $failed++;

                    return;
                }

                SmsMessage::query()->create([
                    'visit_id' => $visit->id,
                    'sms_template_id' => $template?->id,
                    'phone' => $phone,
                    'body' => $text,
                    'device' => $device->target(),
                    'gateway_id' => $gatewayId,
                    'sent_at' => now(),
                ]);

                $visit->update(['customer_informed' => CustomerInformed::SmsSent]);
                $sent++;
            });

        return ['sent' => $sent, 'skipped' => $skipped, 'failed' => $failed, 'enabled' => true];
    }

    /**
     * @return array{0: Carbon, 1: Carbon}
     */
    public function window(?string $day = null): array
    {
        if (filled($day)) {
            $start = Carbon::parse($day)->startOfDay();

            return [$start, $start->copy()->endOfDay()];
        }

        $today = now()->startOfDay();
        $start = $today->copy()->addDay();
        $end = $today->isFriday()
            ? $start->copy()->addDays(2)->endOfDay()
            : $start->copy()->endOfDay();

        return [$start, $end];
    }
}
