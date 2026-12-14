<?php

namespace Tests\Feature;

use App\Enums\CustomerInformed;
use App\Models\Customer;
use App\Models\User;
use App\Models\Visit;
use App\Models\VisitType;
use App\Services\TaskVisitImporter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TaskVisitImportTest extends TestCase
{
    use RefreshDatabase;

    public function test_tasks_are_copied_into_visits_and_types(): void
    {
        $author = User::factory()->create();
        $cabinet = User::factory()->create();
        $doctor = User::factory()->create();
        $customer = Customer::query()->create([
            'name' => 'Aivaras',
            'surname' => 'Karnatka',
            'status' => 'active',
        ]);

        $importer = app(TaskVisitImporter::class);

        $importer->importTypes([
            ['id' => 1, 'name' => 'Konsultacija', 'color' => '#bd2f97', 'time' => 30],
            ['id' => 3, 'name' => 'Be spalvos', 'color' => '', 'time' => 15],
        ]);

        $map = [
            10 => $author->id,
            11 => $cabinet->id,
            12 => $doctor->id,
        ];

        $importer->importVisits([
            [
                'id' => 4,
                'author_id' => 10,
                'cabinet_id' => 11,
                'doctor_id' => 12,
                'client_id' => $customer->id,
                'task_type_id' => 1,
                'date_add' => '2024-05-01 09:00:00',
                'date_start' => '2024-05-02 10:00:00',
                'date_deadline' => '2024-05-02 10:30:00',
                'description' => 'Atvyks po darbo',
                'is_called' => 3,
                'is_first_time' => 1,
            ],
            [
                'id' => 5,
                'author_id' => 10,
                'cabinet_id' => 11,
                'doctor_id' => 12,
                'client_id' => $customer->id,
                'task_type_id' => 3,
                'date_add' => '2024-05-03 09:00:00',
                'date_start' => '2024-05-04 11:00:00',
                'date_deadline' => '2024-05-04 11:15:00',
                'description' => null,
                'is_called' => 0,
            ],
        ], $map);

        $type = VisitType::query()->find(1);
        $this->assertNotNull($type);
        $this->assertSame('Konsultacija', $type->name);
        $this->assertSame('#bd2f97', $type->color);
        $this->assertSame(30, $type->default_time);
        $this->assertSame('#3a87ad', VisitType::query()->find(3)?->color);

        $visit = Visit::query()->find(4);
        $this->assertNotNull($visit);
        $this->assertSame($author->id, $visit->author_id);
        $this->assertSame($cabinet->id, $visit->cabinet_id);
        $this->assertSame($doctor->id, $visit->doctor_id);
        $this->assertSame($customer->id, $visit->customer_id);
        $this->assertSame('Atvyks po darbo', $visit->comment);
        $this->assertSame('2024-05-02 10:00:00', $visit->visit_starts?->format('Y-m-d H:i:s'));
        $this->assertSame('2024-05-02 10:30:00', $visit->visit_ends?->format('Y-m-d H:i:s'));
        $this->assertSame(CustomerInformed::SmsSent, $visit->customer_informed);
        $this->assertTrue($visit->is_first_visit);
        $this->assertFalse(Visit::query()->find(5)?->is_first_visit);
        $this->assertSame('2024-05-01 09:00:00', $visit->created_at?->format('Y-m-d H:i:s'));
        $this->assertNull(Visit::query()->find(5)?->customer_informed);
        $this->assertSame(CustomerInformed::Confirmed->value, $importer->informed(1));
        $this->assertSame(CustomerInformed::NotAnswered->value, $importer->informed(2));
    }
}
