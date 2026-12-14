<?php

namespace Tests\Feature;

use App\Filament\Resources\Notes\NoteResource;
use App\Models\Note;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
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
}
