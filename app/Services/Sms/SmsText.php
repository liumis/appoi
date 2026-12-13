<?php

namespace App\Services\Sms;

use App\Models\Visit;

class SmsText
{
    public const DEFAULT = 'Sveiki! Primename, kad esate užsiregistravę pas gydytoją <%g%>. Vizito laikas: <%d%>.';

    public static function render(string $template, Visit $visit): string
    {
        $visit->loadMissing(['customer', 'doctor', 'visitType']);

        return strtr($template, [
            '<%p%>' => $visit->customer?->displayName() ?? '',
            '<%d%>' => $visit->visit_starts?->timezone(config('app.timezone'))->format('Y-m-d H:i') ?? '',
            '<%pa%>' => $visit->visitType?->name ?? '',
            '<%g%>' => $visit->doctor?->displayName() ?? '',
        ]);
    }
}
