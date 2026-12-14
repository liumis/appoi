<?php

namespace App\Filament\Forms;

use App\Enums\CustomerStatus;
use App\Filament\Resources\Visits\VisitResource;
use App\Models\Customer;
use App\Support\PanelAccess;
use Filament\Actions\Action;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Support\Enums\Alignment;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class InlineCustomer
{
    /**
     * @return array<int, Component|Select>
     */
    public static function fields(): array
    {
        return [
            Select::make('customer_id')
                ->label('Pacientas')
                ->relationship(
                    'customer',
                    'surname',
                    fn (Builder $query, Get $get): Builder => $query->visibleForChoice(
                        (bool) $get('show_archived_customers'),
                        $get('customer_id'),
                    ),
                )
                ->key(fn (Get $get): string => ($get('show_archived_customers') ? 'visit-customers-archived' : 'visit-customers').'-'.((int) $get('customer_revision')))
                ->getOptionLabelFromRecordUsing(fn (Customer $record): string => static::optionLabel($record))
                ->searchable()
                ->searchPrompt(PanelAccess::seesPhones() ? 'Vardas, pavardė arba telefonas' : 'Vardas arba pavardė')
                ->noSearchResultsMessage('Pacientų nerasta')
                ->getSearchResultsUsing(function (string $search, Get $get): array {
                    return Customer::query()
                        ->visibleForChoice((bool) $get('show_archived_customers'), $get('customer_id'))
                        ->matchingSearch($search, PanelAccess::seesPhones())
                        ->orderBy('surname')
                        ->orderBy('name')
                        ->limit(30)
                        ->get()
                        ->mapWithKeys(fn (Customer $customer): array => [$customer->id => static::optionLabel($customer)])
                        ->all();
                })
                ->placeholder('Pasirinkite pacientą')
                ->required()
                ->live()
                ->native(false)
                ->afterStateUpdated(function (Get $get, Set $set, mixed $state): void {
                    PatientReminder::applyCustomer($state, $set);

                    if (blank($state)) {
                        $set('editing_customer', false);

                        return;
                    }

                    if ($get('editing_customer')) {
                        static::fillEditor($state, $set);
                    }
                }),

            Checkbox::make('show_archived_customers')
                ->label('Rodyti archyvuotus')
                ->live()
                ->dehydrated(false)
                ->afterStateUpdated(function (Get $get, Set $set, mixed $state): void {
                    if ($state || blank($get('customer_id'))) {
                        return;
                    }

                    $archived = Customer::query()
                        ->whereKey($get('customer_id'))
                        ->where('status', CustomerStatus::Archived)
                        ->exists();

                    if ($archived) {
                        $set('customer_id', null);
                    }
                }),

            Hidden::make('editing_customer')
                ->default(false)
                ->dehydrated(false),

            Hidden::make('customer_revision')
                ->default(0)
                ->dehydrated(false),

            Actions::make([
                Action::make('customerVisits')
                    ->label('Visi paciento vizitai')
                    ->link()
                    ->url(fn (Get $get): string => VisitResource::getUrl('index', [
                        'filters' => [
                            'customer_id' => ['value' => $get('customer_id')],
                            'visit_date' => ['scope' => 'future'],
                        ],
                    ]))
                    ->openUrlInNewTab(),

                Action::make('editCustomer')
                    ->label('Redaguoti pacientą')
                    ->link()
                    ->cancelParentActions(false)
                    ->action(function (Get $get, Set $set): void {
                        $open = ! $get('editing_customer');
                        $set('editing_customer', $open);

                        if (! $open) {
                            return;
                        }

                        $set('creating_customer', false);
                        static::fillEditor($get('customer_id'), $set);
                    }),
            ])
                ->key('customerVisitsLink')
                ->visible(fn (Get $get): bool => filled($get('customer_id'))),

            Checkbox::make('creating_customer')
                ->label('Naujas pacientas')
                ->live()
                ->dehydrated(false)
                ->columnSpanFull()
                ->afterStateUpdated(function (Set $set, mixed $state): void {
                    if ($state) {
                        $set('editing_customer', false);
                    }
                }),

            Section::make('Naujas pacientas')
                ->visible(fn (Get $get): bool => (bool) $get('creating_customer'))
                ->columns(2)
                ->columnSpanFull()
                ->schema([
                    ...static::personFields('new_customer'),
                    Actions::make([
                        Action::make('saveNewCustomer')
                            ->label('Išsaugoti')
                            ->cancelParentActions(false)
                            ->action(function (Get $get, Set $set, Component $component): void {
                                $customer = static::create(
                                    static::personInput($get, 'new_customer'),
                                    $component->getContainer()->getStatePath(),
                                );

                                $set('customer_id', $customer->getKey());
                                $set('creating_customer', false);
                                static::clearPerson($set, 'new_customer');
                            }),
                    ])
                        ->key('newCustomerActions')
                        ->alignment(Alignment::End)
                        ->columnSpanFull(),
                ]),

            Section::make('Redaguoti pacientą')
                ->visible(fn (Get $get): bool => (bool) $get('editing_customer') && filled($get('customer_id')))
                ->columns(2)
                ->columnSpanFull()
                ->schema([
                    ...static::personFields('edit_customer'),
                    Actions::make([
                        Action::make('saveEditedCustomer')
                            ->label('Išsaugoti')
                            ->cancelParentActions(false)
                            ->action(function (Get $get, Set $set, Component $component): void {
                                $customer = Customer::query()->find($get('customer_id'));

                                if (! $customer) {
                                    return;
                                }

                                static::update(
                                    $customer,
                                    static::personInput($get, 'edit_customer'),
                                    $component->getContainer()->getStatePath(),
                                );

                                $set('editing_customer', false);
                                $set('customer_revision', ((int) $get('customer_revision')) + 1);
                            }),
                    ])
                        ->key('editCustomerActions')
                        ->alignment(Alignment::End)
                        ->columnSpanFull(),
                ]),
        ];
    }

    /**
     * @return array<int, Component>
     */
    private static function personFields(string $prefix): array
    {
        return [
            TextInput::make($prefix.'.name')
                ->label('Vardas')
                ->maxLength(255)
                ->dehydrated(false),

            TextInput::make($prefix.'.surname')
                ->label('Pavardė')
                ->maxLength(255)
                ->dehydrated(false),

            TextInput::make($prefix.'.phone')
                ->label('Telefonas')
                ->tel()
                ->maxLength(60)
                ->dehydrated(false)
                ->visible(fn (): bool => PanelAccess::seesPhones()),

            TextInput::make($prefix.'.email')
                ->label('El. paštas')
                ->email()
                ->maxLength(255)
                ->dehydrated(false),

            DatePicker::make($prefix.'.birthdate')
                ->label('Gimimo data')
                ->native(false)
                ->displayFormat('Y-m-d')
                ->dehydrated(false),

            Checkbox::make($prefix.'.accept_sms')
                ->label('Ar sutinka gauti SMS?')
                ->dehydrated(false),

            Textarea::make($prefix.'.comment')
                ->label('Pastabos')
                ->rows(3)
                ->columnSpanFull()
                ->dehydrated(false),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private static function personInput(Get $get, string $prefix): array
    {
        return [
            'name' => $get($prefix.'.name'),
            'surname' => $get($prefix.'.surname'),
            'phone' => $get($prefix.'.phone'),
            'email' => $get($prefix.'.email'),
            'birthdate' => $get($prefix.'.birthdate'),
            'accept_sms' => (bool) $get($prefix.'.accept_sms'),
            'comment' => $get($prefix.'.comment'),
        ];
    }

    private static function clearPerson(Set $set, string $prefix): void
    {
        $set($prefix.'.name', null);
        $set($prefix.'.surname', null);
        $set($prefix.'.phone', null);
        $set($prefix.'.email', null);
        $set($prefix.'.birthdate', null);
        $set($prefix.'.accept_sms', false);
        $set($prefix.'.comment', null);
    }

    private static function fillEditor(mixed $customerId, Set $set): void
    {
        $customer = Customer::query()->find($customerId);

        if (! $customer) {
            return;
        }

        $set('edit_customer.name', $customer->name);
        $set('edit_customer.surname', $customer->surname);
        $set('edit_customer.phone', $customer->phone);
        $set('edit_customer.email', $customer->email);
        $set('edit_customer.birthdate', $customer->birthdate?->toDateString());
        $set('edit_customer.accept_sms', $customer->accept_sms);
        $set('edit_customer.comment', $customer->comment);
    }

    public static function optionLabel(Customer $customer): string
    {
        $label = $customer->displayName();

        if ($customer->birthdate) {
            $label .= ', '.$customer->birthdate->format('Y-m-d');
        }

        if (PanelAccess::seesPhones() && filled($customer->phone)) {
            $label .= ' ('.$customer->phone.')';
        }

        return $label;
    }

    /**
     * @param  array<string, mixed>  $input
     */
    public static function create(array $input, ?string $statePath = null): Customer
    {
        $validated = static::validated($input, $statePath, 'new_customer');

        return Customer::query()->create([
            ...static::attributes($validated),
            'status' => CustomerStatus::Active,
        ]);
    }

    /**
     * @param  array<string, mixed>  $input
     */
    public static function update(Customer $customer, array $input, ?string $statePath = null): Customer
    {
        $attributes = static::attributes(static::validated($input, $statePath, 'edit_customer'));

        if (! PanelAccess::seesPhones()) {
            unset($attributes['phone']);
        }

        $customer->update($attributes);

        return $customer;
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    private static function validated(array $input, ?string $statePath, string $field): array
    {
        $validator = Validator::make($input, [
            'name' => ['required', 'string', 'max:255'],
            'surname' => ['required', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:60'],
            'email' => ['nullable', 'email', 'max:255'],
            'birthdate' => ['nullable', 'date'],
            'accept_sms' => ['boolean'],
            'comment' => ['nullable', 'string', 'max:5000'],
        ], [
            'name.required' => 'Įveskite vardą.',
            'surname.required' => 'Įveskite pavardę.',
        ]);

        if ($validator->fails()) {
            $prefix = (filled($statePath) ? $statePath.'.' : '').$field.'.';

            throw ValidationException::withMessages(
                collect($validator->errors()->getMessages())
                    ->mapWithKeys(fn (array $messages, string $key): array => [$prefix.$key => $messages])
                    ->all()
            );
        }

        return $validator->validated();
    }

    /**
     * @param  array<string, mixed>  $validated
     * @return array<string, mixed>
     */
    private static function attributes(array $validated): array
    {
        return [
            'name' => $validated['name'],
            'surname' => $validated['surname'],
            'phone' => filled($validated['phone'] ?? null) ? $validated['phone'] : null,
            'email' => filled($validated['email'] ?? null) ? $validated['email'] : null,
            'birthdate' => $validated['birthdate'] ?? null,
            'comment' => filled($validated['comment'] ?? null) ? $validated['comment'] : null,
            'accept_sms' => (bool) ($validated['accept_sms'] ?? false),
        ];
    }
}
