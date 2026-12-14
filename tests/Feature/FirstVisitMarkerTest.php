<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\User;
use App\Models\Visit;
use App\Models\VisitType;
use App\Services\FirstVisitMarker;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FirstVisitMarkerTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_payload_marks_only_the_listed_visits(): void
    {
        $marker = new FirstVisitMarker;
        $visit = $this->visit();
        $other = $this->visit();

        $this->assertSame(1, $marker->mark($marker->decode($marker->encode([$visit->id, 999999]))));
        $this->assertTrue($visit->fresh()->is_first_visit);
        $this->assertFalse($other->fresh()->is_first_visit);
        $this->assertSame(0, $marker->mark([$visit->id]));
    }

    private function visit(): Visit
    {
        $user = User::factory()->create();
        $type = VisitType::query()->firstOrCreate(['name' => 'Konsultacija'], ['color' => '#336699', 'default_time' => 30]);
        $customer = Customer::query()->create(['name' => 'Simonas', 'surname' => 'Stankaitis']);

        return Visit::query()->create([
            'author_id' => $user->id,
            'doctor_id' => $user->id,
            'cabinet_id' => $user->id,
            'customer_id' => $customer->id,
            'visit_type_id' => $type->id,
            'visit_starts' => '2026-11-17 08:30:00',
            'visit_ends' => '2026-11-17 09:00:00',
        ]);
    }
}
