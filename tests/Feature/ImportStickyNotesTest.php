<?php

namespace Tests\Feature;

use App\Models\Note;
use App\Models\User;
use App\Services\StickyNoteImporter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ImportStickyNotesTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_payload_imports_day_notes_once_and_maps_the_author_by_email(): void
    {
        $author = User::factory()->create(['email' => 'Liudas@Example.test']);
        $payload = app(StickyNoteImporter::class)->encode([
            ['date' => '2026-10-16', 'message' => 'Skambinti tiekėjui', 'author_email' => 'liudas@example.test'],
            ['date' => '2025-01-30', 'message' => 'Be autoriaus', 'author_email' => 'nera@example.test'],
            ['date' => 'bloga', 'message' => 'Praleisti', 'author_email' => null],
        ]);

        $this->artisan('notes:import-sticky', ['--payload' => $payload])
            ->expectsOutputToContain('Sukurta: 2. Praleista: 1.')
            ->assertSuccessful();

        $this->artisan('notes:import-sticky', ['--payload' => $payload])
            ->expectsOutputToContain('Sukurta: 0. Praleista: 3.')
            ->assertSuccessful();

        $this->assertSame(2, Note::query()->count());
        $this->assertSame($author->id, Note::query()->whereDate('date', '2026-10-16')->value('user_id'));
        $this->assertNull(Note::query()->whereDate('date', '2025-01-30')->value('user_id'));
    }

    public function test_a_broken_payload_changes_nothing(): void
    {
        $this->artisan('notes:import-sticky', ['--payload' => 'ne-eilute'])
            ->assertFailed();

        $this->assertSame(0, Note::query()->count());
    }
}
