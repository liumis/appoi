<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Filament\Resources\Notes\NoteResource;
use App\Filament\Resources\Notes\Pages\ListNotes;
use App\Models\Note;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class NoteBadgeTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_menu_badge_shows_upcoming_and_all_notes(): void
    {
        $this->travelTo('2026-12-14 11:00:00');
        $user = User::factory()->create();

        foreach (['2026-12-13', '2026-12-14', '2026-12-20'] as $date) {
            Note::query()->create(['date' => $date, 'user_id' => $user->id, 'message' => 'Žinutė']);
        }

        $this->assertSame('2/3', NoteResource::getNavigationBadge());

        $this->actingAs($user)->get('/admin/calendar')->assertOk()->assertSee('2/3');
    }

    public function test_past_notes_are_greyed_out_in_the_list(): void
    {
        $this->travelTo('2026-12-14 11:00:00');
        $user = User::factory()->create(['roles' => [UserRole::Admin]]);
        $past = Note::query()->create(['date' => '2026-12-13', 'user_id' => $user->id, 'message' => 'Praėjo']);
        $today = Note::query()->create(['date' => '2026-12-14', 'user_id' => $user->id, 'message' => 'Šiandien']);

        $this->actingAs($user);

        $classes = fn (Note $note): array => Livewire::test(ListNotes::class)
            ->instance()
            ->getTable()
            ->getRecordClasses($note);

        $this->assertContains('note-row-past', $classes($past));
        $this->assertNotContains('note-row-past', $classes($today));
    }
}
