<?php

namespace Tests\Feature;

use App\Enums\CustomerInformed;
use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Filament\Pages\Reception;
use App\Models\Customer;
use App\Models\Note;
use App\Models\User;
use App\Models\Visit;
use App\Models\VisitType;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Tests\TestCase;

class ReceptionTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_today_is_split_into_cabinet_columns_with_a_now_line(): void
    {
        Carbon::setTestNow('2026-11-21 10:15:00');
        $admin = User::factory()->create(['roles' => [UserRole::Admin]]);
        $doctor = User::factory()->create(['name' => 'Rūta', 'surname' => 'Markulienė', 'roles' => [UserRole::Doctor]]);
        $first = User::factory()->create(['name' => '1.', 'surname' => 'Kabinetas', 'roles' => [UserRole::Room]]);
        $second = User::factory()->create(['name' => '2.', 'surname' => 'Kabinetas', 'roles' => [UserRole::Room]]);
        $archived = User::factory()->create([
            'name' => '9.',
            'surname' => 'Kabinetas',
            'roles' => [UserRole::Room],
            'status' => UserStatus::Archived,
        ]);
        $customer = Customer::query()->create(['name' => 'Irūnas', 'surname' => 'Litvinskas', 'phone' => '+37062264526']);
        $other = Customer::query()->create(['name' => 'Simonas', 'surname' => 'Stankaitis']);
        $type = VisitType::query()->create(['name' => 'Plombavimas', 'color' => '#336699', 'default_time' => 30]);
        $visit = $this->visit($admin, $doctor, $first, $customer, $type, '2026-11-21 10:00:00', '2026-11-21 10:30:00');
        $this->visit($admin, $doctor, $second, $other, $type, '2026-11-22 10:00:00', '2026-11-22 10:30:00');
        $this->visit($admin, $doctor, $archived, $other, $type, '2026-11-21 11:00:00', '2026-11-21 11:30:00');

        $visit->update(['comment' => 'Skauda dantį', 'is_first_visit' => true]);

        $this->actingAs($admin);

        $board = Livewire::test(Reception::class)
            ->assertSee('Registratūra')
            ->assertSeeInOrder(['1. Kabinetas', '2. Kabinetas'])
            ->assertDontSee('9. Kabinetas')
            ->assertSee('Irūnas Litvinskas')
            ->assertDontSee('Simonas Stankaitis')
            ->assertSeeHtml('data-now-line')
            ->assertSeeHtml('<strong>Plombavimas</strong>')
            ->assertSeeHtml('is-first')
            ->assertSeeHtml('<strong>Pirminis vizitas</strong>')
            ->assertSee('Komentaras: Skauda dantį')
            ->assertSee('10:00 – 10:30')
            ->instance()
            ->board();

        $this->assertSame('2026-11-21, šeštadienis', $board['label']);
        $this->assertEqualsWithDelta(23.214, $board['now'], 0.2);
        $this->assertSame($visit->id, $board['columns'][0]['visits'][0]['id']);
        $this->assertTrue($board['columns'][0]['visits'][0]['current']);
        $this->assertSame([], $board['columns'][1]['visits']);

        $long = $this->visit($admin, $doctor, $second, $other, $type, '2025-12-02 16:00:00', '2026-12-02 17:00:00');
        $again = Livewire::test(Reception::class)->instance()->board();

        $this->assertNotContains($long->id, array_column($again['columns'][1]['visits'], 'id'));
    }

    public function test_notes_of_the_viewed_day_are_shown(): void
    {
        Carbon::setTestNow('2026-11-21 09:00:00');
        $admin = User::factory()->create(['name' => 'Liudas', 'surname' => 'Admin', 'roles' => [UserRole::Admin]]);
        Note::query()->create(['date' => '2026-11-21', 'user_id' => $admin->id, 'message' => 'Šiandien remontas']);
        Note::query()->create(['date' => '2026-11-22', 'user_id' => $admin->id, 'message' => 'Rytoj laisva']);

        $this->actingAs($admin);

        Livewire::test(Reception::class)
            ->assertSee('Šiandien remontas')
            ->assertDontSee('Rytoj laisva')
            ->call('nextDay')
            ->assertSee('Rytoj laisva')
            ->assertDontSee('Šiandien remontas')
            ->call('nextDay')
            ->assertDontSeeHtml('reception-notes')
            ->mountAction('createNote', ['date' => '2026-11-23'])
            ->fillForm(['message' => 'Naujas pranešimas'])
            ->callMountedAction()
            ->assertHasNoFormErrors()
            ->assertSee('Naujas pranešimas');

        $note = Note::query()->where('message', 'Naujas pranešimas')->first();

        $this->assertSame('2026-11-23', $note->date->toDateString());

        Livewire::test(Reception::class)
            ->call('deleteNote', $note->id)
            ->assertDontSee('Naujas pranešimas');

        $this->assertNull($note->fresh());
    }

    public function test_clicking_a_visit_opens_the_calendar_form_and_a_slot_prefills_the_cabinet(): void
    {
        Carbon::setTestNow('2026-11-21 09:00:00');
        $admin = User::factory()->create(['roles' => [UserRole::Admin]]);
        $doctor = User::factory()->create(['roles' => [UserRole::Doctor]]);
        $cabinet = User::factory()->create(['name' => '3.', 'surname' => 'Kabinetas', 'roles' => [UserRole::Room]]);
        $customer = Customer::query()->create(['name' => 'Asta', 'surname' => 'Testienė']);
        $type = VisitType::query()->create(['name' => 'Higiena', 'color' => '#3a87ad', 'default_time' => 30]);
        $visit = $this->visit($admin, $doctor, $cabinet, $customer, $type, '2026-11-21 09:00:00', '2026-11-21 09:30:00');
        $visit->update(['customer_informed' => CustomerInformed::SmsSent]);

        $this->actingAs($admin);

        Livewire::test(Reception::class)
            ->call('openVisit', $visit->id)
            ->assertActionMounted('editVisit')
            ->assertMountedActionModalSee('Aprašymas')
            ->assertMountedActionModalSee('Receptas')
            ->call('refreshBoard')
            ->assertActionMounted('editVisit');

        Livewire::test(Reception::class)
            ->call('toggleInformed', $visit->id);

        $visit->refresh();
        $this->assertNull($visit->customer_informed);

        Livewire::test(Reception::class)
            ->call('toggleArrived', $visit->id)
            ->assertSee('reception-arrived');

        $visit->refresh();
        $this->assertTrue($visit->arrived);

        Livewire::test(Reception::class)
            ->call('openSlot', $cabinet->id, '2026-11-21', 8 * 60)
            ->assertActionMounted('createVisit')
            ->assertSchemaStateSet([
                'cabinet_id' => $cabinet->id,
                'visit_starts' => '2026-11-21 08:00',
                'visit_ends' => '2026-11-21 08:30',
            ]);
    }

    public function test_a_visit_can_be_dragged_only_inside_its_cabinet_column(): void
    {
        Carbon::setTestNow('2026-11-21 09:00:00');
        $admin = User::factory()->create(['roles' => [UserRole::Admin]]);
        $doctor = User::factory()->create(['roles' => [UserRole::Doctor]]);
        $cabinet = User::factory()->create(['name' => '1.', 'surname' => 'Kabinetas', 'roles' => [UserRole::Room]]);
        $customer = Customer::query()->create(['name' => 'Asta', 'surname' => 'Testienė']);
        $type = VisitType::query()->create(['name' => 'Higiena', 'color' => '#3a87ad', 'default_time' => 30]);
        $visit = $this->visit($admin, $doctor, $cabinet, $customer, $type, '2026-11-21 09:00:00', '2026-11-21 09:30:00');
        $long = $this->visit($admin, $doctor, $cabinet, $customer, $type, '2026-11-21 12:00:00', '2026-11-22 13:00:00');

        $this->actingAs($admin);

        Livewire::test(Reception::class)
            ->call('moveWithinColumn', $visit->id, '2026-11-21', 8 * 60 + 7, 9 * 60 + 7)
            ->assertReturned(true);

        $visit->refresh();

        $this->assertSame($cabinet->id, $visit->cabinet_id);
        $this->assertSame('2026-11-21 08:00:00', $visit->visit_starts->format('Y-m-d H:i:s'));
        $this->assertSame('2026-11-21 09:00:00', $visit->visit_ends->format('Y-m-d H:i:s'));

        Livewire::test(Reception::class)
            ->call('moveWithinColumn', $visit->id, '2026-11-21', 6 * 60, 7 * 60)
            ->assertReturned(false);

        $this->assertSame('2026-11-21 08:00:00', $visit->refresh()->visit_starts->format('Y-m-d H:i:s'));

        Livewire::test(Reception::class)
            ->call('moveWithinColumn', $long->id, '2026-11-21', 13 * 60, 14 * 60)
            ->assertReturned(false);

        $this->assertSame('2026-11-22 13:00:00', $long->refresh()->visit_ends->format('Y-m-d H:i:s'));
    }

    private function visit(User $author, User $doctor, User $cabinet, Customer $customer, VisitType $type, string $starts, string $ends): Visit
    {
        return Visit::query()->create([
            'author_id' => $author->id,
            'doctor_id' => $doctor->id,
            'cabinet_id' => $cabinet->id,
            'customer_id' => $customer->id,
            'visit_type_id' => $type->id,
            'visit_starts' => $starts,
            'visit_ends' => $ends,
        ]);
    }
}
