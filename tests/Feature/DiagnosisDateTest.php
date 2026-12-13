<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Filament\Resources\Visits\Pages\EditVisit;
use App\Models\Customer;
use App\Models\User;
use App\Models\Visit;
use App\Models\VisitType;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Tests\TestCase;

class DiagnosisDateTest extends TestCase
{
    use RefreshDatabase;

    public function test_an_empty_diagnosis_date_defaults_to_today_and_is_not_stored_alone(): void
    {
        Carbon::setTestNow('2026-11-22 12:00:00');
        $admin = User::factory()->create(['roles' => [UserRole::Admin]]);
        $visit = $this->visit($admin);
        $this->actingAs($admin);

        Livewire::test(EditVisit::class, ['record' => $visit->id])
            ->assertSee('YYYY-MM-DD HH:mm')
            ->assertSchemaStateSet(['diagnosis_date' => '2026-11-22'])
            ->fillForm(['comment' => 'Pastaba'])
            ->call('save')
            ->assertHasNoFormErrors();

        $visit->refresh();
        $this->assertNull($visit->diagnosis_date);

        Livewire::test(EditVisit::class, ['record' => $visit->id])
            ->fillForm([
                'diagnosis_code' => 'K02.1',
                'diagnosis_date' => null,
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $visit->refresh();
        $this->assertSame('K02.1', $visit->diagnosis_code);
        $this->assertSame('2026-11-22', $visit->diagnosis_date?->toDateString());
    }

    private function visit(User $admin): Visit
    {
        $doctor = User::factory()->create(['roles' => [UserRole::Doctor]]);
        $cabinet = User::factory()->create(['roles' => [UserRole::Room]]);
        $customer = Customer::query()->create(['name' => 'Asta', 'surname' => 'Testiene']);
        $type = VisitType::query()->create(['name' => 'Patikra', 'color' => '#336699', 'default_time' => 30]);

        return Visit::query()->create([
            'author_id' => $admin->id,
            'cabinet_id' => $cabinet->id,
            'doctor_id' => $doctor->id,
            'customer_id' => $customer->id,
            'visit_type_id' => $type->id,
            'visit_starts' => '2026-11-22 09:00:00',
            'visit_ends' => '2026-11-22 09:30:00',
        ]);
    }
}
