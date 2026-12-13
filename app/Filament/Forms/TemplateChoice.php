<?php

namespace App\Filament\Forms;

use Filament\Forms\Components\Select;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Illuminate\Database\Eloquent\Model;

class TemplateChoice
{
    /**
     * @param  class-string<Model>  $model
     * @param  array<string, string>  $fields
     */
    public static function make(string $name, string $model, array $fields, bool $keepFilled = false, bool $overwrite = false): Select
    {
        return Select::make($name)
            ->label('Šablonas')
            ->placeholder('Pildyti ranka')
            ->helperText('Pasirinkus laukai užsipildo. Numatytasis užkraunamas automatiškai, kai forma tuščia.')
            ->options(function () use ($model): array {
                return $model::query()
                    ->orderBy('name')
                    ->get()
                    ->mapWithKeys(function (Model $template): array {
                        $label = (string) $template->getAttribute('name');

                        if ($template->getAttribute('is_default')) {
                            $label .= ' (numatytasis)';
                        }

                        return [$template->getKey() => $label];
                    })
                    ->all();
            })
            ->searchable()
            ->native(false)
            ->dehydrated(false)
            ->live()
            ->afterStateHydrated(function (Select $component, Get $get, Set $set) use ($model, $fields, $keepFilled, $overwrite): void {
                if (filled($component->getState())) {
                    return;
                }

                $template = $model::query()->where('is_default', true)->first();

                if (! $template instanceof Model) {
                    return;
                }

                if (! $overwrite) {
                    foreach ($fields as $to) {
                        if (filled($get($to))) {
                            return;
                        }
                    }
                }

                $component->state($template->getKey());
                self::apply($template, $set, $fields, $keepFilled);
            })
            ->afterStateUpdated(function (mixed $state, Set $set) use ($model, $fields, $keepFilled): void {
                if (blank($state)) {
                    return;
                }

                $template = $model::query()->find($state);

                if (! $template instanceof Model) {
                    return;
                }

                self::apply($template, $set, $fields, $keepFilled);
            })
            ->columnSpanFull();
    }

    /**
     * @param  array<string, string>  $fields
     */
    private static function apply(Model $template, Set $set, array $fields, bool $keepFilled): void
    {
        foreach ($fields as $from => $to) {
            $value = $template->getAttribute($from);

            if ($keepFilled && blank($value)) {
                continue;
            }

            $set($to, filled($value) ? $value : null);
        }
    }
}
