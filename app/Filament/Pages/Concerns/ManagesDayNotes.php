<?php

namespace App\Filament\Pages\Concerns;

use App\Models\Note;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;

trait ManagesDayNotes
{
    public function openNote(string $date): void
    {
        $this->mountAction('createNote', [
            'date' => $date,
        ]);
    }

    public function deleteNote(int|string $note): void
    {
        Note::query()->whereKey($note)->delete();

        $this->dispatch('notes-refresh');
    }

    public function updateNote(int|string $note, string $name, string $message): bool
    {
        $record = Note::query()->find($note);
        $name = trim((string) preg_replace('/\s+/u', ' ', $name));
        $message = trim($message);

        if (! $record || $name === '' || mb_strlen($name) > 255 || $message === '' || mb_strlen($message) > 5000) {
            return false;
        }

        [$first, $last] = array_pad(explode(' ', $name, 2), 2, null);

        $record->update([
            'name' => $first,
            'surname' => filled($last) ? $last : null,
            'message' => $message,
        ]);

        $this->dispatch('notes-refresh');

        return true;
    }

    public function createNoteAction(): Action
    {
        return Action::make('createNote')
            ->modalHeading('Pranešimo pridėjimas')
            ->modalDescription('Įrašykite norimą žinutę dienos pranešimui')
            ->modalSubmitActionLabel('Pridėti')
            ->modalCancelActionLabel('Atšaukti')
            ->successNotificationTitle('Pranešimas pridėtas')
            ->schema([
                Textarea::make('message')
                    ->label('Žinutė')
                    ->placeholder('Žinutė')
                    ->required()
                    ->rows(3)
                    ->maxLength(5000),
            ])
            ->action(function (array $data, array $arguments): void {
                Note::query()->create([
                    'date' => $arguments['date'],
                    'user_id' => auth()->id(),
                    'message' => $data['message'],
                ]);

                $this->dispatch('notes-refresh');
            });
    }
}
