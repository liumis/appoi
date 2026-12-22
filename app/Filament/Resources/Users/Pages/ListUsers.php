<?php

namespace App\Filament\Resources\Users\Pages;

use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Filament\Resources\Users\UserResource;
use App\Models\CompanySetting;
use App\Models\User;
use Filament\Actions\CreateAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class ListUsers extends ListRecords
{
    protected static string $resource = UserResource::class;

    /**
     * @var array<string, list<mixed>>
     */
    private const CELL_RULES = [
        'username' => ['required', 'string', 'max:255', 'alpha_dash'],
        'name' => ['required', 'string', 'max:255'],
        'surname' => ['nullable', 'string', 'max:255'],
        'email' => ['required', 'email', 'max:255'],
        'has_email_authentication' => ['required', 'boolean'],
        'espbi_enabled' => ['required', 'boolean'],
        'phone' => ['nullable', 'string', 'max:50'],
        'position' => ['nullable', 'string', 'max:5000'],
        'espbi_practitioner_id' => ['nullable', 'regex:/^\d+$/', 'max:20'],
        'status' => ['required', 'in:active,disabled,archived'],
    ];

    /**
     * @var array<string, string>
     */
    private const CELL_MESSAGES = [
        'username.required' => 'Įveskite vartotojo vardą.',
        'username.alpha_dash' => 'Vartotojo varde galima naudoti raides, skaičius, brūkšnelius ir pabraukimus.',
        'username.unique' => 'Toks vartotojo vardas jau yra.',
        'name.required' => 'Įveskite vardą.',
        'email.required' => 'Įveskite el. paštą.',
        'email.email' => 'El. paštas neteisingas.',
        'email.unique' => 'Toks el. paštas jau yra.',
        'espbi_practitioner_id.regex' => 'ESPBI numerį sudaro skaitmenys.',
        'espbi_practitioner_id.max' => 'ESPBI numeris per ilgas.',
        'status.required' => 'Pasirinkite būseną.',
        'status.in' => 'Tokios būsenos nėra.',
    ];

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->label('Naujas vartotojas'),
        ];
    }

    public function saveUserCell(int|string $record, string $field, mixed $value): bool
    {
        $user = UserResource::getEloquentQuery()->findOrFail($record);

        if ($field === 'allowed_ips') {
            return $this->saveAllowedIps($user, $value);
        }

        if (in_array($field, ['espbi_practitioner_id', 'espbi_enabled'], true) && ! CompanySetting::espbiEnabled()) {
            return false;
        }

        if ($field === 'espbi_enabled' && ! $user->roles?->contains(UserRole::Doctor)) {
            return false;
        }

        if (! array_key_exists($field, self::CELL_RULES)) {
            return false;
        }

        if (is_string($value)) {
            $value = trim($value);

            if ($value === '') {
                $value = null;
            }
        }

        $rules = self::CELL_RULES[$field];

        if (in_array($field, ['username', 'email'], true)) {
            $rules[] = Rule::unique(User::class, $field)->ignore($user);
        }

        $validator = Validator::make(
            [$field => $value],
            [$field => $rules],
            self::CELL_MESSAGES,
        );

        if ($validator->fails()) {
            Notification::make()
                ->title($validator->errors()->first())
                ->danger()
                ->send();

            return false;
        }

        $validated = $validator->validated();

        if ($field === 'status' && $user->is(auth()->user()) && $validated['status'] !== UserStatus::Active->value) {
            Notification::make()
                ->title('Savo būsenos neišjungėme.')
                ->danger()
                ->send();

            return false;
        }

        $user->update($validated);

        return true;
    }

    private function saveAllowedIps(User $user, mixed $value): bool
    {
        foreach (User::ipTokens($value) as $ip) {
            if (User::canonicalIp($ip) === null) {
                Notification::make()
                    ->title('Neteisingas IP adresas: '.$ip)
                    ->danger()
                    ->send();

                return false;
            }
        }

        $ips = User::normalizeAllowedIps($value);

        $user->update([
            'allowed_ips' => $ips === [] ? null : $ips,
        ]);

        return true;
    }
}
