<?php

namespace App\Filament\Forms;

use Closure;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;

class EspbiPersonalCode
{
    public const CUSTOMER_SESSION_KEY = 'espbi_personal_codes';

    /**
     * @var list<string>
     */
    public const FIELDS = [
        'espbi_personal_code_arrival',
        'espbi_personal_code_e025',
        'espbi_personal_code_diagnosis',
        'espbi_personal_code_referral',
        'espbi_personal_code_prescription',
        'espbi_personal_code_sign',
    ];

    public static function field(string $name): TextInput
    {
        return TextInput::make($name)
            ->label('Paciento asmens kodas')
            ->maxLength(11)
            ->dehydrated(false)
            ->live(onBlur: true)
            ->placeholder('11 skaitmenų')
            ->extraFieldWrapperAttributes([
                'class' => 'espbi-personal-code',
            ])
            ->extraInputAttributes(fn (TextInput $component): array => [
                'inputmode' => 'numeric',
                'autocomplete' => 'off',
                'spellcheck' => 'false',
                'x-on:input' => "const digits=[...\$el.value].filter(c=>'0123456789'.includes(c)).join(''); if (digits.length!==11 && \$el.value.trim()!=='') return; const value=digits.length===11 ? digits : ''; const root=\$el.closest('.fi-modal') || document; root.querySelectorAll('.espbi-personal-code input').forEach((input) => { if (input!==\$el && input.value!==value) input.value=value }); \$wire.set('{$component->getStatePath()}', value)",
            ])
            ->helperText('Į duomenų bazę neįrašomas. Kituose žingsniuose išlieka, kol šis langas atidarytas.')
            ->afterStateUpdatedJs(<<<'JS'
                const value = String($state ?? '');
                if (value !== '' && !/^\d{11}$/.test(value)) return;
                const root = $el.closest('.fi-modal') || document;
                root.querySelectorAll('.espbi-personal-code input').forEach((input) => { if (input.value !== value) input.value = value });
            JS)
            ->afterStateUpdated(function (mixed $state, Get $get, Set $set, TextInput $component): void {
                $value = self::digits($state);

                if ($value === false) {
                    return;
                }

                foreach (self::FIELDS as $field) {
                    $shown = $get($field);

                    if (! (($value === null && blank($shown)) || (string) $shown === (string) $value)) {
                        $set($field, $value);
                    }

                    $path = $component->resolveRelativeStatePath($field);
                    $sibling = $component->getRootContainer()->getComponentByStatePath(
                        $path,
                        withHidden: true,
                        withAbsoluteStatePath: true,
                    );

                    if ($sibling instanceof TextInput) {
                        $sibling->partiallyRender();
                    }
                }
            })
            ->rules([
                fn (): Closure => function (string $attribute, mixed $value, Closure $fail): void {
                    if (blank($value)) {
                        return;
                    }

                    if (self::normalize($value) === '') {
                        $fail('Asmens kodą sudaro 11 skaitmenų.');
                    }
                },
            ])
            ->columnSpanFull();
    }

    public static function normalize(mixed $value): string
    {
        $digits = self::digits($value);

        return is_string($digits) ? $digits : '';
    }

    public static function rememberForCustomer(int|string $customerId, mixed $value): void
    {
        $digits = self::digits($value);

        if ($digits === false) {
            return;
        }

        $codes = session(self::CUSTOMER_SESSION_KEY, []);
        $codes = is_array($codes) ? $codes : [];
        $id = (string) $customerId;

        if ($digits === null) {
            unset($codes[$id]);
        } else {
            $codes[$id] = $digits;
        }

        session([self::CUSTOMER_SESSION_KEY => $codes]);
    }

    public static function forgetCustomer(int|string $customerId): void
    {
        self::rememberForCustomer($customerId, null);
    }

    /**
     * @return array<string, string>
     */
    public static function customerCodes(): array
    {
        $stored = session(self::CUSTOMER_SESSION_KEY, []);

        if (! is_array($stored)) {
            return [];
        }

        $codes = [];

        foreach ($stored as $id => $code) {
            if (is_string($code) && preg_match('/^\d{11}$/', $code) === 1) {
                $codes[(string) $id] = $code;
            }
        }

        return $codes;
    }

    /**
     * @return string|null|false Null clears the code. False means the value is not 11 digits yet.
     */
    private static function digits(mixed $value): string|null|false
    {
        if (blank($value)) {
            return null;
        }

        $digits = preg_replace('/\D+/', '', (string) $value) ?? '';

        return preg_match('/^\d{11}$/', $digits) === 1 ? $digits : false;
    }
}
