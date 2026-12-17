<?php

namespace App\Filament\Resources\Customers\Pages;

use App\Enums\CustomerStatus;
use App\Filament\Resources\Customers\CustomerResource;
use App\Models\Customer;
use App\Support\PanelAccess;
use Filament\Actions\CreateAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class ListCustomers extends ListRecords
{
    protected static string $resource = CustomerResource::class;

    /**
     * @var array<string, list<mixed>>
     */
    private const CELL_RULES = [
        'name' => ['required', 'string', 'max:255'],
        'surname' => ['nullable', 'string', 'max:255'],
        'phone' => ['nullable', 'string', 'max:60'],
        'email' => ['nullable', 'email', 'max:255'],
        'birthdate' => ['nullable', 'date'],
        'status' => ['required'],
        'accept_sms' => ['required', 'boolean'],
        'accept_email' => ['required', 'boolean'],
        'comment' => ['nullable', 'string', 'max:5000'],
    ];

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->label('Naujas pacientas'),
        ];
    }

    public function saveCustomerCell(int|string $record, string $field, mixed $value): bool
    {
        if (! array_key_exists($field, self::CELL_RULES) || ($field === 'phone' && ! PanelAccess::seesPhones())) {
            return false;
        }

        $customer = Customer::withTrashed()->findOrFail($record);

        if ($customer->trashed()) {
            return false;
        }

        if (is_string($value)) {
            $value = trim($value);

            if ($value === '') {
                $value = null;
            }
        }

        $rules = self::CELL_RULES[$field];

        if ($field === 'status') {
            $rules[] = Rule::enum(CustomerStatus::class);
        }

        $validator = Validator::make(
            [$field => $value],
            [$field => $rules],
        );

        if ($validator->fails()) {
            Notification::make()
                ->title($validator->errors()->first())
                ->danger()
                ->send();

            return false;
        }

        $customer->update($validator->validated());

        return true;
    }
}
