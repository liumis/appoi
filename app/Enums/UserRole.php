<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum UserRole: string implements HasLabel
{
    case Admin = 'admin';
    case Registrator = 'registrator';
    case Manager = 'manager';
    case Doctor = 'doctor';
    case Room = 'room';

    public function getLabel(): string
    {
        return match ($this) {
            self::Admin => 'Administratorius',
            self::Registrator => 'Registratorius',
            self::Manager => 'Vadovas',
            self::Doctor => 'Gydytojas',
            self::Room => 'Kabinetas',
        };
    }

    public function rank(): int
    {
        return match ($this) {
            self::Admin => 50,
            self::Manager => 40,
            self::Registrator => 30,
            self::Room => 20,
            self::Doctor => 10,
        };
    }
}
