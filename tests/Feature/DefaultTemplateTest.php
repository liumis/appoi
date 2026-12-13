<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Filament\Resources\Visits\Pages\EditVisit;
use App\Models\ArrivalTemplate;
use App\Models\Customer;
use App\Models\User;
use App\Models\Visit;
use App\Models\VisitDescription;
use App\Models\VisitType;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class DefaultTemplateTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_one_template_of_a_kind_can_be_the_default(): void
    {
        $first = VisitDescription::query()->create([
            'name' => 'Pirmas',
            'treatment' => 'Vienas',
            'is_default' => true,
        ]);
        $second = VisitDescription::query()->create([
            'name' => 'Antras',
            'treatment' => 'Du',
            'is_default' => true,
        ]);

        $this->assertFalse($first->refresh()->is_default);
        $this->assertTrue($second->is_default);

        $second->is_default = false;
        $second->save();

        $this->assertFalse($first->refresh()->is_default);
        $this->assertFalse($second->refresh()->is_default);
    }

    public function test_a_default_description_fills_an_empty_visit_and_leaves_a_started_one(): void
    {
        $admin = User::factory()->create(['roles' => [UserRole::Admin]]);
        $visit = $this->visit($admin);
        $template = VisitDescription::query()->create([
            'name' => 'Higiena',
            'complaint' => 'Kraujuoja dantenos.',
            'treatment' => 'Atlikta higiena.',
            'is_default' => true,
        ]);
        $this->actingAs($admin);

        Livewire::test(EditVisit::class, ['record' => $visit->id])
            ->assertSchemaStateSet([
                'e025_template' => $template->id,
                'e025_complaint' => 'Kraujuoja dantenos.',
                'e025_treatment' => 'Atlikta higiena.',
            ]);

        $visit->update(['e025_complaint' => 'Skauda dantį.']);

        Livewire::test(EditVisit::class, ['record' => $visit->id])
            ->assertSchemaStateSet([
                'e025_complaint' => 'Skauda dantį.',
                'e025_treatment' => null,
            ]);
    }

    public function test_a_default_arrival_template_replaces_the_built_in_choices(): void
    {
        $admin = User::factory()->create(['roles' => [UserRole::Admin]]);
        $visit = $this->visit($admin);
        $template = ArrivalTemplate::query()->create([
            'name' => 'Virtualus',
            'help_type' => 'planned',
            'event_class' => 'virtual',
            'is_default' => true,
        ]);
        $this->actingAs($admin);

        Livewire::test(EditVisit::class, ['record' => $visit->id])
            ->assertSchemaStateSet([
                'arrival_template' => $template->id,
                'help_type' => 'planned',
                'event_class' => 'virtual',
            ]);
    }

    private function visit(User $admin): Visit
    {
        $doctor = User::factory()->create(['roles' => [UserRole::Doctor]]);
        $cabinet = User::factory()->create(['roles' => [UserRole::Room]]);
        $customer = Customer::query()->create(['name' => 'Asta', 'surname' => 'Testiene']);
        $type = VisitType::query()->create(['name' => 'Gydymas', 'color' => '#336699', 'default_time' => 30]);

        return Visit::query()->create([
            'author_id' => $admin->id,
            'doctor_id' => $doctor->id,
            'cabinet_id' => $cabinet->id,
            'customer_id' => $customer->id,
            'visit_type_id' => $type->id,
            'visit_starts' => '2026-11-23 10:00:00',
            'visit_ends' => '2026-11-23 10:30:00',
        ]);
    }
}
