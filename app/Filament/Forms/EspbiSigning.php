<?php

namespace App\Filament\Forms;

use App\Models\User;
use App\Models\Visit;
use App\Services\Espbi\DoctorArrivalAuth;
use App\Services\Espbi\EspbiDocuments;
use App\Services\Espbi\SignVisitDocuments;
use Filament\Actions\Action;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Enums\Alignment;
use Illuminate\Support\Arr;
use Throwable;

class EspbiSigning
{
    /**
     * @return array<int, Component>
     */
    public static function fields(): array
    {
        return [
            EspbiPersonalCode::field('espbi_personal_code_sign'),

            TextInput::make('espbi_arrival_code')
                ->label('Gydytojo kodas')
                ->helperText('Jei atvykimas dar nenusiųstas, kodas išsiunčiamas gydytojo el. paštu. Galioja 15 min.')
                ->maxLength(6)
                ->dehydrated(false)
                ->visible(fn (?Visit $record): bool => $record instanceof Visit && EspbiArrivalCode::needs($record))
                ->columnSpanFull(),

            Actions::make([
                Action::make('sendEspbiArrivalCode')
                    ->label('Siųsti kodą gydytojui')
                    ->cancelParentActions(false)
                    ->visible(fn (?Visit $record): bool => $record instanceof Visit && EspbiArrivalCode::needs($record))
                    ->action(function (Visit $record): void {
                        try {
                            EspbiArrivalCode::request([$record]);
                        } catch (Throwable $exception) {
                            Notification::make()
                                ->title($exception->getMessage())
                                ->danger()
                                ->send();

                            return;
                        }

                        Notification::make()
                            ->title('Kodas išsiųstas gydytojo el. paštu.')
                            ->success()
                            ->send();
                    }),
            ])
                ->key('espbiArrivalCodeActions')
                ->visible(fn (?Visit $record): bool => $record instanceof Visit && EspbiArrivalCode::needs($record))
                ->columnSpanFull(),

            Placeholder::make('espbi_sign_hint')
                ->hiddenLabel()
                ->content('Rodomi šio vizito ir kiti šio paciento išsaugoti, dar nepasirašyti dokumentai. Aprašymas ir diagnozė pasirašomi kartu. Pasirašius teksto nelieka: išsaugoma sukūrimo data ir ESPBI numeris.')
                ->dehydrated(false)
                ->columnSpanFull(),

            Placeholder::make('espbi_sign_empty')
                ->hiddenLabel()
                ->content('Nėra nepasirašytų dokumentų.')
                ->dehydrated(false)
                ->visible(fn (?Visit $record): bool => self::pending($record) === [])
                ->columnSpanFull(),

            CheckboxList::make('espbi_to_sign')
                ->label('Nepasirašyti dokumentai')
                ->options(fn (?Visit $record): array => EspbiDocuments::options($record))
                ->descriptions(fn (?Visit $record): array => collect(EspbiDocuments::options($record))
                    ->mapWithKeys(fn (string $label, string $document): array => [$document => EspbiDocuments::summary($record, $document)])
                    ->filter()
                    ->all())
                ->extraFieldWrapperAttributes(['class' => 'espbi-sign-documents'])
                ->columns(1)
                ->dehydrated(false)
                ->visible(fn (?Visit $record): bool => EspbiDocuments::options($record) !== [])
                ->columnSpanFull(),

            CheckboxList::make('espbi_other_to_sign')
                ->label('Kiti šio paciento vizitai')
                ->options(fn (?Visit $record): array => EspbiDocuments::elsewhere($record))
                ->descriptions(fn (?Visit $record): array => self::elsewhereDescriptions($record))
                ->extraFieldWrapperAttributes(['class' => 'espbi-sign-documents'])
                ->columns(1)
                ->dehydrated(false)
                ->visible(fn (?Visit $record): bool => EspbiDocuments::elsewhere($record) !== [])
                ->columnSpanFull(),

            Actions::make([
                Action::make('signEspbiDocuments')
                    ->label('Pasirašyti')
                    ->icon('heroicon-s-pencil-square')
                    ->extraAttributes(['class' => 'unsigned-sign'], merge: true)
                    ->cancelParentActions(false)
                    ->action(function (Visit $record, Get $get, Action $action): void {
                        $personalCode = EspbiPersonalCode::normalize($get('espbi_personal_code_sign'));
                        $selected = array_values(array_filter((array) $get('espbi_to_sign')));
                        $others = self::otherGroups($record, (array) $get('espbi_other_to_sign'));

                        if ($selected === [] && $others === []) {
                            Notification::make()
                                ->title('Pažymėkite dokumentus, kuriuos norite pasirašyti.')
                                ->danger()
                                ->send();

                            return;
                        }

                        try {
                            self::confirmArrival($record, $others, (string) $get('espbi_arrival_code'));

                            if ($selected !== []) {
                                $url = app(SignVisitDocuments::class)->begin($record, $selected, $others, $personalCode);
                            } else {
                                $first = array_shift($others);
                                $visit = Visit::query()
                                    ->where('customer_id', $record->customer_id)
                                    ->find($first['visit_id'] ?? 0);
                                if (! $visit instanceof Visit) {
                                    return;
                                }
                                $url = app(SignVisitDocuments::class)->begin($visit, $first['documents'], $others, $personalCode);
                            }
                        } catch (Throwable $exception) {
                            Notification::make()
                                ->title($exception->getMessage())
                                ->danger()
                                ->send();

                            return;
                        }

                        EspbiPersonalCode::forgetCustomer($record->customer_id);
                        $action->getLivewire()->redirect($url, navigate: false);
                    }),
            ])
                ->key('espbiSignActions')
                ->alignment(Alignment::Start)
                ->visible(fn (?Visit $record): bool => self::pending($record) !== [])
                ->columnSpanFull(),
        ];
    }

    /**
     * @param  list<array{visit_id: int, documents: list<string>}>  $others
     */
    private static function confirmArrival(Visit $record, array $others, string $code): void
    {
        $visits = [$record];

        foreach ($others as $other) {
            $visit = Visit::query()
                ->where('customer_id', $record->customer_id)
                ->find($other['visit_id'] ?? 0);

            if ($visit instanceof Visit) {
                $visits[] = $visit;
            }
        }

        $doctors = EspbiArrivalCode::doctors($visits);

        if ($doctors->isEmpty()) {
            return;
        }

        if ($doctors->count() > 1) {
            throw new \RuntimeException('Kelių gydytojų atvykimus patvirtinkite nepasirašytų dokumentų eilėje.');
        }

        if (trim($code) === '') {
            EspbiArrivalCode::request($visits);

            throw new \RuntimeException('Gydytojui išsiųstas kodas. Įveskite jį ir pasirašykite dar kartą.');
        }

        $doctor = $doctors->first();

        if ($doctor instanceof User) {
            app(DoctorArrivalAuth::class)->confirm($doctor, $code);
        }
    }

    /**
     * @return list<string>
     */
    private static function pending(?Visit $visit): array
    {
        return [
            ...array_keys(EspbiDocuments::options($visit)),
            ...array_keys(EspbiDocuments::elsewhere($visit)),
        ];
    }

    /**
     * @return array<string, string>
     */
    private static function elsewhereDescriptions(?Visit $visit): array
    {
        $descriptions = [];

        foreach (EspbiDocuments::elsewhere($visit) as $key => $label) {
            if (preg_match('/^(\d+)-([a-z0-9]+)$/', $key, $match) !== 1 || ! $visit instanceof Visit) {
                continue;
            }

            $other = Visit::query()
                ->where('customer_id', $visit->customer_id)
                ->find($match[1]);
            $summary = $other instanceof Visit ? EspbiDocuments::summary($other, $match[2]) : null;

            if ($summary !== null) {
                $descriptions[$key] = $summary;
            }
        }

        return $descriptions;
    }

    /**
     * @param  array<mixed>  $keys
     * @return list<array{visit_id: int, documents: list<string>}>
     */
    private static function otherGroups(Visit $record, array $keys): array
    {
        $groups = [];

        foreach (Arr::flatten($keys) as $key) {
            if (! is_string($key) || preg_match('/^(\d+)-([a-z0-9]+)$/', $key, $match) !== 1) {
                continue;
            }

            $visit = Visit::query()
                ->where('customer_id', $record->customer_id)
                ->find($match[1]);

            if (! $visit instanceof Visit || ! array_key_exists($match[2], EspbiDocuments::options($visit))) {
                continue;
            }

            $groups[$visit->id][] = $match[2];
        }

        $pending = [];

        foreach ($groups as $visitId => $documents) {
            $pending[] = [
                'visit_id' => (int) $visitId,
                'documents' => array_values(array_unique($documents)),
            ];
        }

        return $pending;
    }
}
