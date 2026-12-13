<?php

namespace Tests\Feature;

use App\Enums\ScheduleType;
use App\Models\User;
use App\Models\WorkSchedule;
use App\Services\WorkScheduleImporter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WorkScheduleImportTest extends TestCase
{
    use RefreshDatabase;

    public function test_old_work_and_online_blocks_become_schedules(): void
    {
        $doctor = User::factory()->create();
        $importer = app(WorkScheduleImporter::class);

        $work = $importer->importMany([
            [
                'user_id' => 8,
                'week_day' => 3,
                'time_start' => '09:00',
                'time_end' => '17:00',
                'full_start_date' => '2027-02-24 09:00:00',
                'full_end_date' => '2027-02-24 17:00:00',
            ],
            [
                'user_id' => 99,
                'time_start' => '08:00',
                'time_end' => '12:00',
                'full_start_date' => '2027-02-24 08:00:00',
                'full_end_date' => '2027-02-24 12:00:00',
            ],
            [
                'user_id' => 8,
                'time_start' => '08:00',
                'time_end' => '21:00',
                'full_start_date' => '2024-11-21 08:00:00',
                'full_end_date' => '2024-11-22 21:00:00',
            ],
        ], ScheduleType::Work, [8 => $doctor->id]);

        $online = $importer->importMany([
            [
                'user_id' => 8,
                'time_start' => '11:00',
                'time_end' => '16:00',
                'full_start_date' => '2025-07-30 11:00:00',
                'full_end_date' => '2025-07-30 16:00:00',
            ],
        ], ScheduleType::Online, [8 => $doctor->id]);

        $this->assertSame(2, $work);
        $this->assertSame(1, $online);
        $this->assertSame(3, WorkSchedule::query()->count());

        $block = WorkSchedule::query()->where('type', ScheduleType::Work)->whereDate('starts_at', '2027-02-24')->first();

        $this->assertNotNull($block);
        $this->assertSame($doctor->id, $block->user_id);
        $this->assertSame(3, $block->week_day);
        $this->assertSame('09:00', $block->time_start);
        $this->assertSame('17:00', $block->time_end);

        $corrected = WorkSchedule::query()->whereDate('starts_at', '2024-11-21')->first();

        $this->assertSame('2024-11-21 21:00:00', $corrected->ends_at->format('Y-m-d H:i:s'));
        $this->assertSame(ScheduleType::Online, WorkSchedule::query()->where('type', ScheduleType::Online)->first()->type);

        $again = $importer->importMany([
            [
                'user_id' => 8,
                'time_start' => '09:00',
                'time_end' => '18:00',
                'full_start_date' => '2027-02-24 09:00:00',
                'full_end_date' => '2027-02-24 18:00:00',
            ],
        ], ScheduleType::Work, [8 => $doctor->id]);

        $this->assertSame(1, $again);
        $this->assertSame(3, WorkSchedule::query()->count());
        $this->assertSame('18:00', $block->fresh()->time_end);
    }
}
