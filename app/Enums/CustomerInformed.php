<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum CustomerInformed: string implements HasColor, HasLabel
{
    case SmsSent = 'sms_sent';
    case Confirmed = 'confirmed';
    case NotAnswered = 'not_answered';

    public function getLabel(): string
    {
        return match ($this) {
            self::SmsSent => 'Išsiųstas SMS',
            self::Confirmed => 'Patvirtinta',
            self::NotAnswered => 'Nepakėlė',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::SmsSent => 'warning',
            self::Confirmed => 'success',
            self::NotAnswered => 'gray',
        };
    }
}
