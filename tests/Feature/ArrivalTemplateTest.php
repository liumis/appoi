<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Filament\Resources\ArrivalTemplates\Pages\CreateArrivalTemplate;
use App\Filament\Resources\ArrivalTemplates\Pages\EditArrivalTemplate;
use App\Filament\Resources\ArrivalTemplates\Pages\ListArrivalTemplates;
use App\Filament\Resources\Visits\Pages\EditVisit;
use App\Models\ArrivalTemplate;
use App\Models\Customer;
use App\Models\User;
use App\Models\Visit;
use App\Models\VisitType;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class ArrivalTemplateTest extends TestCase
{
    use RefreshDatabase;

    public function test_an_arrival_template_can_be_created_edited_and_deleted(): void
    {
        $admin = User::factory()->create(['roles' => [UserRole::Admin]]);
        $this->actingAs($admin);

        Livewire::test(CreateArrivalTemplate::class)
            ->fillForm([
                'name' => 'Be privalomų',
                'help_type' => null,
                'event_class' => null,
            ])
            ->call('create')
            ->assertHasFormErrors(['help_type', 'event_class']);

        Livewire::test(CreateArrivalTemplate::class)
            ->fillForm([
                'name' => 'Planinis ambulatorinis',
                'help_type' => 'planned',
                'event_class' => 'ambulatory',
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $template = ArrivalTemplate::query()->where('name', 'Planinis ambulatorinis')->first();

        $this->assertNotNull($template);
        $this->assertSame('planned', $template->help_type);
        $this->assertSame('ambulatory', $template->event_class);
        $this->assertNull($template->encounter_type);

        Livewire::test(ListArrivalTemplates::class)
            ->assertSee('Atvykimai')
            ->assertSee('Planinis ambulatorinis')
            ->call('saveTemplateCell', $template->id, 'event_class', 'virtual')
            ->assertOk();

        $this->assertSame('virtual', $template->refresh()->event_class);

        Livewire::test(EditArrivalTemplate::class, ['record' => $template->getRouteKey()])
            ->assertSee('Pagalbos tipas')
            ->assertSee('Atvykimo įvykis')
            ->assertSee('Atvykimo tipas')
            ->assertSee('Aptarnavimo būdas')
            ->fillForm(['service_reason' => 'documentation'])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame('documentation', $template->refresh()->service_reason);

        Livewire::test(ListArrivalTemplates::class)
            ->callTableAction('delete', $template);

        $this->assertNull(ArrivalTemplate::query()->find($template->id));
    }

    public function test_an_arrival_template_fills_only_the_fields_it_has(): void
    {
        $admin = User::factory()->create(['roles' => [UserRole::Admin]]);
        $doctor = User::factory()->create(['roles' => [UserRole::Doctor]]);
        $cabinet = User::factory()->create(['roles' => [UserRole::Room]]);
        $customer = Customer::query()->create(['name' => 'Asta', 'surname' => 'Testiene']);
        $type = VisitType::query()->create(['name' => 'Gydymas', 'color' => '#336699', 'default_time' => 30]);
        $visit = Visit::query()->create([
            'author_id' => $admin->id,
            'doctor_id' => $doctor->id,
            'cabinet_id' => $cabinet->id,
            'customer_id' => $customer->id,
            'visit_type_id' => $type->id,
            'visit_starts' => '2026-11-23 10:00:00',
            'visit_ends' => '2026-11-23 10:30:00',
        ]);
        $template = ArrivalTemplate::query()->create([
            'name' => 'Virtualus',
            'event_class' => 'virtual',
        ]);
        $this->actingAs($admin);

        Livewire::test(EditVisit::class, ['record' => $visit->id])
            ->assertSee('Atvykimas')
            ->fillForm(['help_type' => 'emergency_assistance'])
            ->fillForm(['arrival_template' => $template->id])
            ->assertSchemaStateSet([
                'help_type' => 'emergency_assistance',
                'event_class' => 'virtual',
            ]);
    }
}
