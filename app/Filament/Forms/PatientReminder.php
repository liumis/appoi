<?php

namespace App\Filament\Forms;

use App\Models\Customer;
use App\Models\User;
use App\Models\Visit;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;

class PatientReminder
{
    public static function tab(): Tab
    {
        return Tab::make('Priminimas')
            ->badge(function (Get $get): ?int {
                return self::assigned($get('reminder_on'), $get('reminder'), $get('reminder_doctor_id')) ? 1 : null;
            })
            ->schema([
                DatePicker::make('reminder_on')
                    ->label('Data')
                    ->native(false)
                    ->displayFormat('Y-m-d')
                    ->live()
                    ->afterStateHydrated(function (DatePicker $component, mixed $record): void {
                        if ($record instanceof Visit && $record->exists) {
                            $component->state($record->customer?->reminder_on?->toDateString());
                        }
                    }),

                Select::make('reminder_doctor_id')
                    ->label('Gydytojas')
                    ->options(fn (Get $get): array => User::doctorChoices(false, $get('reminder_doctor_id')))
                    ->searchable()
                    ->preload()
                    ->native(false)
                    ->placeholder('Nenurodytas')
                    ->live()
                    ->afterStateHydrated(function (Select $component, mixed $record): void {
                        if ($record instanceof Visit && $record->exists) {
                            $component->state($record->customer?->reminder_doctor_id);
                        }
                    }),

                Textarea::make('reminder')
                    ->label('Tekstas')
                    ->rows(4)
                    ->columnSpanFull()
                    ->live(onBlur: true)
                    ->afterStateHydrated(function (Textarea $component, mixed $record): void {
                        if ($record instanceof Visit && $record->exists) {
                            $component->state($record->customer?->reminder);
                        }
                    }),
            ])
            ->columns(2)
            ->visible(fn (Get $get): bool => filled($get('customer_id')));
    }

    public static function assigned(mixed $date, mixed $text, mixed $doctorId = null): bool
    {
        $text = is_string($text) ? trim($text) : $text;

        return filled($date) || filled($text) || filled($doctorId);
    }

    public static function applyCustomer(mixed $customerId, Set $set): void
    {
        $customer = filled($customerId) ? Customer::query()->find($customerId) : null;

        $set('reminder_on', $customer?->reminder_on?->toDateString());
        $set('reminder', $customer?->reminder);
        $set('reminder_doctor_id', $customer?->reminder_doctor_id);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{reminder_on: mixed, reminder: ?string, reminder_doctor_id: int|string|null}
     */
    public static function pull(array &$data): array
    {
        $text = $data['reminder'] ?? null;
        $text = is_string($text) ? trim($text) : $text;

        $reminder = [
            'reminder_on' => filled($data['reminder_on'] ?? null) ? $data['reminder_on'] : null,
            'reminder' => filled($text) ? $text : null,
            'reminder_doctor_id' => filled($data['reminder_doctor_id'] ?? null) ? $data['reminder_doctor_id'] : null,
        ];

        unset($data['reminder_on'], $data['reminder'], $data['reminder_doctor_id']);

        return $reminder;
    }

    /**
     * @param  array{reminder_on: mixed, reminder: ?string, reminder_doctor_id?: int|string|null}  $reminder
     */
    public static function save(int|string|null $customerId, array $reminder): void
    {
        if (blank($customerId)) {
            return;
        }

        Customer::query()->find($customerId)?->update($reminder);
    }
}
