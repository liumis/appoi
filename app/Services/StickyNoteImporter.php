<?php

namespace App\Services;

use App\Models\Note;
use App\Models\User;
use Illuminate\Support\Str;
use InvalidArgumentException;

class StickyNoteImporter
{
    /**
     * @param  list<array{date: string, message: string, author_email: ?string}>  $rows
     */
    public function encode(array $rows): string
    {
        return base64_encode((string) gzencode((string) json_encode($rows, JSON_UNESCAPED_UNICODE), 9));
    }

    /**
     * @return list<array{date: string, message: string, author_email: ?string}>
     */
    public function decode(string $payload): array
    {
        $json = @gzdecode((string) base64_decode(trim($payload), true));
        $rows = is_string($json) ? json_decode($json, true) : null;

        if (! is_array($rows) || ! array_is_list($rows)) {
            throw new InvalidArgumentException('Neteisinga eilutė.');
        }

        return $rows;
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return array{created: int, skipped: int}
     */
    public function import(array $rows): array
    {
        $users = User::query()
            ->pluck('id', 'email')
            ->mapWithKeys(fn (int $id, string $email): array => [Str::lower($email) => $id]);

        $created = 0;
        $skipped = 0;

        foreach ($rows as $row) {
            $date = (string) ($row['date'] ?? '');
            $message = trim((string) ($row['message'] ?? ''));

            if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) !== 1 || $message === '') {
                $skipped++;

                continue;
            }

            if (Note::query()->whereDate('date', $date)->where('message', $message)->exists()) {
                $skipped++;

                continue;
            }

            Note::query()->create([
                'date' => $date,
                'message' => $message,
                'user_id' => $users[Str::lower(trim((string) ($row['author_email'] ?? '')))] ?? null,
            ]);

            $created++;
        }

        return ['created' => $created, 'skipped' => $skipped];
    }
}
