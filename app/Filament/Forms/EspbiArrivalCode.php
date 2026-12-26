<?php

namespace App\Filament\Forms;

use App\Models\User;
use App\Models\Visit;
use App\Services\Espbi\DoctorArrivalAuth;
use Filament\Forms\Components\TextInput;
use Illuminate\Support\Collection;

class EspbiArrivalCode
{
    public static function field(User $doctor): TextInput
    {
        $name = $doctor->listedName() ?: 'gydytojas';

        return TextInput::make('arrival_code_'.$doctor->id)
            ->label('Kodas gydytojui '.$name)
            ->helperText('Kodas išsiųstas gydytojo el. paštu. Galioja 15 min.')
            ->maxLength(6)
            ->required()
            ->autocomplete('off')
            ->extraInputAttributes([
                'inputmode' => 'numeric',
                'autocomplete' => 'one-time-code',
            ]);
    }

    public static function needs(Visit $visit): bool
    {
        $visit->loadMissing('doctor');

        return $visit->arrival_prepared_at !== null
            && $visit->espbi_arrived_at === null
            && $visit->doctor instanceof User
            && ! app(DoctorArrivalAuth::class)->confirmed($visit->doctor);
    }

    /**
     * @param  iterable<int, Visit>  $visits
     * @return Collection<int, User>
     */
    public static function doctors(iterable $visits): Collection
    {
        return collect($visits)
            ->filter(fn (mixed $visit): bool => $visit instanceof Visit && self::needs($visit))
            ->map(function (Visit $visit): User {
                $visit->loadMissing('doctor');

                return $visit->doctor;
            })
            ->filter(fn (mixed $doctor): bool => $doctor instanceof User)
            ->unique('id')
            ->values();
    }

    /**
     * @param  iterable<int, Visit>  $visits
     */
    public static function request(iterable $visits): void
    {
        $auth = app(DoctorArrivalAuth::class);

        foreach (self::doctors($visits) as $doctor) {
            $auth->request($doctor);
        }
    }

    /**
     * @param  iterable<int, Visit>  $visits
     * @param  array<string, mixed>  $data
     */
    public static function confirm(iterable $visits, array $data): void
    {
        $auth = app(DoctorArrivalAuth::class);

        foreach (self::doctors($visits) as $doctor) {
            $auth->confirm($doctor, (string) ($data['arrival_code_'.$doctor->id] ?? ''));
        }
    }
}
