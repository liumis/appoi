<?php

namespace Tests\Feature;

use App\Enums\ScheduleType;
use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Filament\Pages\WorkScheduleCalendar;
use App\Filament\Pages\WorkSchedules;
use App\Models\User;
use App\Models\WorkSchedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class WorkScheduleTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_list_shows_only_doctors(): void
    {
        $admin = User::factory()->create([
            'status' => UserStatus::Active,
            'roles' => [UserRole::Admin],
        ]);
        $doctor = User::factory()->create([
            'name' => 'Agnė',
            'surname' => 'Markevičienė',
            'roles' => [UserRole::Doctor],
        ]);
        $room = User::factory()->create(['roles' => [UserRole::Room]]);
        $disabled = User::factory()->create(['roles' => [UserRole::Doctor], 'status' => UserStatus::Disabled]);
        $archived = User::factory()->create(['roles' => [UserRole::Doctor], 'status' => UserStatus::Archived]);

        $this->actingAs($admin);

        Livewire::test(WorkSchedules::class)
            ->assertCanSeeTableRecords([$doctor, $disabled])
            ->assertCanNotSeeTableRecords([$admin, $room, $archived]);
    }

    public function test_a_schedule_can_be_drawn_moved_cloned_and_removed(): void
    {
        $admin = User::factory()->create(['roles' => [UserRole::Admin]]);
        $doctor = User::factory()->create(['roles' => [UserRole::Doctor], 'color' => '#2f00ff']);

        $this->actingAs($admin);

        $page = Livewire::test(WorkScheduleCalendar::class, [
            'doctor' => $doctor->id,
            'type' => ScheduleType::Work->value,
        ]);

        $page->call('createSchedule', '2026-11-16 08:30:00', '2026-11-16 17:30:00');

        $schedule = WorkSchedule::query()->first();

        $this->assertNotNull($schedule);
        $this->assertSame($doctor->id, $schedule->user_id);
        $this->assertSame(ScheduleType::Work, $schedule->type);
        $this->assertSame('08:30', $schedule->time_start);
        $this->assertSame('17:30', $schedule->time_end);
        $this->assertSame(1, $schedule->week_day);

        $page->call('createSchedule', '2026-11-16 08:30:00', '2026-11-17 10:00:00');
        $this->assertSame(1, WorkSchedule::query()->count());

        $page->call('moveSchedule', $schedule->id, '2026-11-17 10:00:00', '2026-11-17 18:00:00');
        $schedule->refresh();
        $this->assertSame('2026-11-17 10:00:00', $schedule->starts_at->format('Y-m-d H:i:s'));
        $this->assertSame('18:00', $schedule->time_end);

        $copy = $page->instance()->cloneSchedule($schedule->id);
        $this->assertNotSame($schedule->id, $copy);
        $this->assertSame(2, WorkSchedule::query()->count());

        $events = $page->instance()->events('2026-11-16', '2026-11-22');
        $this->assertCount(2, $events);
        $this->assertSame('#2f00ff', $events[0]['backgroundColor']);

        $page->call('confirmDelete', $schedule->id)
            ->callMountedAction();

        $this->assertSame(1, WorkSchedule::query()->count());
    }

    public function test_a_room_has_no_schedule_calendar(): void
    {
        $admin = User::factory()->create(['roles' => [UserRole::Admin]]);
        $room = User::factory()->create(['roles' => [UserRole::Room]]);

        $this->actingAs($admin);

        Livewire::test(WorkScheduleCalendar::class, [
            'doctor' => $room->id,
            'type' => ScheduleType::Work->value,
        ])->assertStatus(404);
    }
}
