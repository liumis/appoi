<?php

namespace Tests\Feature;

use App\Enums\ScheduleType;
use App\Enums\UserRole;
use App\Filament\Pages\FreeSlots;
use App\Models\Customer;
use App\Models\User;
use App\Models\Visit;
use App\Models\VisitType;
use App\Models\WorkSchedule;
use App\Services\FreeSlots as FreeSlotSearch;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Tests\TestCase;

class FreeSlotsTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_the_nearest_openings_follow_the_work_schedule_and_skip_visits(): void
    {
        Carbon::setTestNow('2026-11-24 08:00:00');

        $doctor = User::factory()->create(['name' => 'Agnė', 'surname' => 'Markevičienė', 'roles' => [UserRole::Doctor]]);
        $other = User::factory()->create(['roles' => [UserRole::Doctor]]);
        $cabinet = User::factory()->create(['roles' => [UserRole::Room]]);
        $patient = Customer::query()->create(['name' => 'Simonas', 'surname' => 'Stankaitis']);
        $type = VisitType::query()->create(['name' => 'Konsultacija', 'color' => '#3a87ad', 'default_time' => 30]);

        $this->schedule($doctor, '2026-11-24 09:00:00', '2026-11-24 11:00:00');
        $this->schedule($doctor, '2026-11-24 09:30:00', '2026-11-24 10:00:00', ScheduleType::Online);
        $this->schedule($other, '2026-11-24 09:00:00', '2026-11-24 12:00:00');
        $this->visit($doctor, $cabinet, $patient, $type, '2026-11-24 09:00:00', '2026-11-24 09:30:00');
        $this->visit($other, $cabinet, $patient, $type, '2026-11-24 09:30:00', '2026-11-24 10:30:00');

        $slots = app(FreeSlotSearch::class)->search($doctor->id, 30, Carbon::parse('2026-11-24'));

        $this->assertSame('2026-11-24 09:30', $slots[0]['starts']);
        $this->assertSame('2026-11-24 10:00', $slots[0]['ends']);
        $this->assertSame('2026-11-24, antradienis, 09:30–10:00', $slots[0]['label']);
        $this->assertSame('2026-11-24 10:00', $slots[2]['starts']);
        $this->assertSame('2026-11-24 10:30', $slots[array_key_last($slots)]['starts']);

        $hour = app(FreeSlotSearch::class)->search($doctor->id, 60, Carbon::parse('2026-11-24'));

        $this->assertSame(['2026-11-24 09:30', '2026-11-24 09:45', '2026-11-24 10:00'], array_column($hour, 'starts'));
    }

    public function test_past_minutes_and_gaps_shorter_than_the_visit_are_skipped(): void
    {
        Carbon::setTestNow('2026-11-24 09:20:00');

        $doctor = User::factory()->create(['roles' => [UserRole::Doctor]]);
        $this->schedule($doctor, '2026-11-24 09:00:00', '2026-11-24 10:00:00');
        $this->schedule($doctor, '2026-11-25 09:10:00', '2026-11-25 09:40:00');

        $slots = app(FreeSlotSearch::class)->search($doctor->id, 30, Carbon::parse('2026-11-24'));

        $this->assertSame(['2026-11-24 09:30'], array_column($slots, 'starts'));
    }

    public function test_the_page_lists_the_openings(): void
    {
        Carbon::setTestNow('2026-11-24 08:00:00');

        $admin = User::factory()->create(['roles' => [UserRole::Admin]]);
        $doctor = User::factory()->create(['name' => 'Agnė', 'surname' => 'Markevičienė', 'roles' => [UserRole::Doctor]]);
        $this->schedule($doctor, '2026-11-24 09:00:00', '2026-11-24 09:30:00');
        $this->actingAs($admin);

        Livewire::test(FreeSlots::class)
            ->assertSee('120 min.')
            ->assertSee('8 val.')
            ->fillForm([
                'doctor_id' => $doctor->id,
                'minutes' => 30,
                'date_from' => '2026-11-24',
            ])
            ->call('search')
            ->assertSet('openings.0.label', '2026-11-24, antradienis, 09:00–09:30')
            ->assertSet('emptyMessage', null)
            ->assertSee('09:00–09:30')
            ->assertSee('Kurti vizitą')
            ->call('openCreate', '2026-11-24 09:00', '2026-11-24 09:30')
            ->assertActionMounted('createVisit')
            ->assertSchemaStateSet([
                'doctor_id' => $doctor->id,
                'visit_starts' => '2026-11-24 09:00',
                'visit_ends' => '2026-11-24 09:30',
            ]);

        Livewire::test(FreeSlots::class)
            ->fillForm([
                'doctor_id' => $doctor->id,
                'minutes' => 60,
                'date_from' => '2026-11-24',
            ])
            ->call('search')
            ->assertSet('openings', [])
            ->assertSet('emptyMessage', 'Per artimiausias 28 dienas laisvų laikų nerasta.');
    }

    public function test_a_visit_type_sets_the_duration_and_is_prefilled_on_the_new_visit(): void
    {
        Carbon::setTestNow('2026-11-24 08:00:00');

        $admin = User::factory()->create(['roles' => [UserRole::Admin]]);
        $doctor = User::factory()->create(['roles' => [UserRole::Doctor]]);
        $type = VisitType::query()->create(['name' => 'Konsultacija', 'color' => '#3a87ad', 'default_time' => 75]);
        $this->schedule($doctor, '2026-11-24 09:00:00', '2026-11-24 11:00:00');
        $this->actingAs($admin);

        Livewire::test(FreeSlots::class)
            ->set('data.doctor_id', $doctor->id)
            ->set('data.visit_type_id', $type->id)
            ->assertSet('data.minutes', 75)
            ->assertSee('75 min.')
            ->set('data.date_from', '2026-11-24')
            ->call('search')
            ->assertSet('openings.0.time', '09:00–10:15')
            ->assertSee('Konsultacija')
            ->call('openCreate', '2026-11-24 09:00', '2026-11-24 10:15')
            ->assertActionMounted('createVisit')
            ->assertSchemaStateSet([
                'doctor_id' => $doctor->id,
                'visit_type_id' => $type->id,
                'visit_starts' => '2026-11-24 09:00',
                'visit_ends' => '2026-11-24 10:15',
            ]);
    }

    private function schedule(User $doctor, string $start, string $end, ScheduleType $type = ScheduleType::Work): void
    {
        $record = new WorkSchedule([
            'user_id' => $doctor->id,
            'type' => $type,
        ]);
        $record->place(Carbon::parse($start), Carbon::parse($end));
        $record->save();
    }

    private function visit(User $doctor, User $cabinet, Customer $customer, VisitType $type, string $start, string $end): void
    {
        Visit::query()->create([
            'author_id' => $doctor->id,
            'doctor_id' => $doctor->id,
            'cabinet_id' => $cabinet->id,
            'customer_id' => $customer->id,
            'visit_type_id' => $type->id,
            'visit_starts' => $start,
            'visit_ends' => $end,
        ]);
    }
}
