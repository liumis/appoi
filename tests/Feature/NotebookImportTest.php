<?php

namespace Tests\Feature;

use App\Models\Note;
use App\Models\User;
use App\Services\NotebookImporter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class NotebookImportTest extends TestCase
{
    use RefreshDatabase;

    public function test_notebooks_become_notes_with_the_person_and_comment(): void
    {
        $author = User::factory()->create();

        $processed = app(NotebookImporter::class)->importMany([
            [
                'id' => 348,
                'name' => 'Irma',
                'last_name' => 'Jazdauskaitė',
                'phone' => '+37068685822',
                'address' => 'Registruota pas Agnę 12.18 dieną',
                'date_add' => '2026-10-23 14:56:40',
                'fos_user_id' => 6,
            ],
            [
                'id' => 351,
                'name' => '  ',
                'last_name' => 'Tuščias',
                'phone' => '',
                'address' => 'nera',
                'date_add' => '2026-11-19 11:44:51',
                'fos_user_id' => 6,
            ],
        ], [6 => $author->id]);

        $this->assertSame(1, $processed);

        $note = Note::query()->find(348);

        $this->assertNotNull($note);
        $this->assertSame('2026-10-23', $note->date->toDateString());
        $this->assertSame('Irma', $note->name);
        $this->assertSame('Jazdauskaitė', $note->surname);
        $this->assertSame('+37068685822', $note->phone);
        $this->assertSame('Registruota pas Agnę 12.18 dieną', $note->message);
        $this->assertSame($author->id, $note->user_id);
        $this->assertNull(Note::query()->find(351));
    }
}
