<?php

namespace App\Filament\Tables;

use Filament\Actions\DeleteAction;
use Filament\Tables\Columns\TextColumn;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class TemplateTable
{
    /**
     * @param  list<string>  $summaryFields
     * @param  array<string, string>  $labels
     * @param  array<string, array<string, string>>  $options
     */
    public static function name(string $name, array $summaryFields, array $labels, array $options = []): TextColumn
    {
        return TextColumn::make($name)
            ->label('Pavadinimas')
            ->view('filament.tables.columns.double-click')
            ->viewData([
                'editor' => 'text',
                'method' => 'saveTemplateCell',
                'options' => [],
                'bold' => true,
                'summaryFields' => $summaryFields,
                'detailLabels' => $labels,
                'detailOptions' => $options,
            ])
            ->disabledClick()
            ->searchable(query: function (Builder $query, string $search) use ($labels): void {
                $query->where(function (Builder $query) use ($search, $labels): void {
                    $query->where('name', 'like', "%{$search}%");

                    foreach (array_keys($labels) as $field) {
                        $query->orWhere($field, 'like', "%{$search}%");
                    }
                });
            })
            ->sortable();
    }

    public static function deleteAction(): DeleteAction
    {
        return DeleteAction::make()
            ->icon('heroicon-o-trash')
            ->iconButton()
            ->label('Ištrinti')
            ->requiresConfirmation()
            ->modalHeading('Ištrinti šabloną?')
            ->modalDescription('Šablonas bus pašalintas ir nebegalės būti parinktas.')
            ->modalSubmitActionLabel('Ištrinti')
            ->modalCancelActionLabel('Atšaukti');
    }

    /**
     * @param  list<string>  $fields
     * @param  array<string, string>  $labels
     * @param  array<string, array<string, string>>  $options
     */
    public static function line(Model $record, array $fields, array $labels, array $options): string
    {
        $parts = [];

        foreach ($fields as $field) {
            $value = self::display($record, $field, $options);

            if ($value === null) {
                continue;
            }

            $parts[] = $value;
        }

        return implode(' · ', $parts);
    }

    /**
     * @param  array<string, string>  $labels
     * @param  array<string, array<string, string>>  $options
     */
    public static function tooltip(Model $record, array $labels, array $options): string
    {
        $lines = [];

        foreach ($labels as $field => $label) {
            $value = self::display($record, $field, $options);

            if ($value === null) {
                continue;
            }

            $lines[] = $label.': '.$value;
        }

        return implode("\n", $lines);
    }

    /**
     * @param  array<string, array<string, string>>  $options
     */
    private static function display(Model $record, string $field, array $options): ?string
    {
        $value = $record->getAttribute($field);

        if (blank($value)) {
            return null;
        }

        $value = trim((string) $value);

        if ($value === '') {
            return null;
        }

        $label = $options[$field][$value] ?? null;

        return filled($label) ? (string) $label : $value;
    }
}
