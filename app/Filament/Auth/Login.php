<?php

namespace App\Filament\Auth;

use App\Models\BlockedIp;
use App\Models\User;
use Filament\Auth\Http\Responses\Contracts\LoginResponse;
use Filament\Auth\Pages\Login as BaseLogin;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Component;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Validation\ValidationException;
use SensitiveParameter;

class Login extends BaseLogin
{
    private bool $rejectedByIp = false;

    private bool $blockedIp = false;

    public function authenticate(): ?LoginResponse
    {
        if (BlockedIp::contains(request()->ip())) {
            $this->blockedIp = true;
            $this->throwFailureValidationException();
        }

        return parent::authenticate();
    }

    public function getHeading(): string|Htmlable|null
    {
        return null;
    }

    protected function getEmailFormComponent(): Component
    {
        return TextInput::make('email')
            ->label('Login, el paštas arba telefonas')
            ->required()
            ->maxLength(255)
            ->autocomplete('username')
            ->autofocus();
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function getCredentialsFromFormData(#[SensitiveParameter] array $data): array
    {
        $user = User::findForLogin((string) ($data['email'] ?? ''));
        session(['auth.attempted_login' => trim((string) ($data['email'] ?? ''))]);

        return [
            'id' => function ($query) use ($user): void {
                $user
                    ? $query->whereKey($user->getKey())
                    : $query->whereRaw('0 = 1');
            },
            'password' => $data['password'],
        ];
    }

    protected function getRememberFormComponent(): Component
    {
        return Hidden::make('remember')->default(false);
    }

    protected function isUserAllowedToAccessPanel(Authenticatable $user): bool
    {
        if ($user instanceof User && ! $user->allowsIp(request()->ip())) {
            $this->rejectedByIp = true;
            session(['auth.rejected_by_ip' => true]);

            return false;
        }

        return parent::isUserAllowedToAccessPanel($user);
    }

    protected function throwFailureValidationException(): never
    {
        if ($this->blockedIp || session()->pull('auth.ip_just_blocked') === true) {
            throw ValidationException::withMessages([
                'data.email' => 'Šis IP adresas užblokuotas.',
            ]);
        }

        if ($this->rejectedByIp) {
            throw ValidationException::withMessages([
                'data.email' => 'Prisijungimas iš šio IP adreso neleidžiamas.',
            ]);
        }

        parent::throwFailureValidationException();
    }
}
