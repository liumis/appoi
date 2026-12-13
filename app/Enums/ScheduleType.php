<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum ScheduleType: string implements HasLabel
{
    case Work = 'work';
    case Online = 'online';

    public function getLabel(): string
    {
        return match ($this) {
            self::Work => 'Darbo grafikas',
            self::Online => 'Online vizitai',
        };
    }
}
