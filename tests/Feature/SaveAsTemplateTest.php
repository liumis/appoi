<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Filament\Pages\Calendar;
use App\Filament\Resources\Visits\Pages\EditVisit;
use App\Models\ArrivalTemplate;
use App\Models\Customer;
use App\Models\PrescriptionTemplate;
use App\Models\ReferralTemplate;
use App\Models\User;
use App\Models\Visit;
use App\Models\VisitDescription;
use App\Models\VisitType;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class SaveAsTemplateTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_checked_box_asks_for_a_name_and_stores_the_form_as_a_template(): void
    {
        $admin = User::factory()->create(['roles' => [UserRole::Admin]]);
        $visit = $this->visit($admin);
        $this->actingAs($admin);

        Livewire::test(EditVisit::class, ['record' => $visit->id])
            ->assertSee('Išsaugoti kaip šabloną')
            ->assertFormFieldHidden('e025_template_name')
            ->set('data.save_e025_template', true)
            ->assertFormFieldVisible('e025_template_name')
            ->fillForm([
                'save_e025_template' => true,
                'e025_template_name' => 'Higiena iš vizito',
                'e025_complaint' => 'Skauda dantį.',
                'e025_treatment' => 'Atlikta higiena.',
            ])
            ->call('save')
            ->assertHasNoFormErrors()
            ->assertSchemaStateSet([
                'save_e025_template' => false,
                'e025_template_name' => null,
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $template = VisitDescription::query()->where('name', 'Higiena iš vizito')->first();

        $this->assertNotNull($template);
        $this->assertSame('Skauda dantį.', $template->complaint);
        $this->assertSame('Atlikta higiena.', $template->treatment);
        $this->assertFalse($template->is_default);
        $this->assertSame(1, VisitDescription::query()->count());

        $visit->refresh();
        $this->assertSame('Skauda dantį.', $visit->e025_complaint);
        $this->assertSame('Atlikta higiena.', $visit->e025_treatment);
    }

    public function test_an_unchecked_form_does_not_create_a_template(): void
    {
        $admin = User::factory()->create(['roles' => [UserRole::Admin]]);
        $visit = $this->visit($admin);
        $this->actingAs($admin);

        Livewire::test(EditVisit::class, ['record' => $visit->id])
            ->fillForm([
                'e025_complaint' => 'Skauda dantį.',
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame(0, VisitDescription::query()->count());
        $this->assertSame('Skauda dantį.', $visit->refresh()->e025_complaint);
    }

    public function test_a_template_name_is_required_and_a_referral_needs_its_note(): void
    {
        $admin = User::factory()->create(['roles' => [UserRole::Admin]]);
        $visit = $this->visit($admin);
        $this->actingAs($admin);

        Livewire::test(EditVisit::class, ['record' => $visit->id])
            ->fillForm([
                'save_e025_template' => true,
                'e025_template_name' => null,
                'e025_complaint' => 'Skauda dantį.',
            ])
            ->call('save')
            ->assertHasFormErrors(['e025_template_name' => 'required']);

        Livewire::test(EditVisit::class, ['record' => $visit->id])
            ->fillForm([
                'save_referral_template' => true,
                'referral_template_name' => 'Chirurgui',
                'referral_note' => null,
            ])
            ->call('save')
            ->assertHasFormErrors(['referral_template_name']);

        $this->assertSame(0, VisitDescription::query()->count());
        $this->assertSame(0, ReferralTemplate::query()->count());
        $this->assertNull($visit->refresh()->e025_complaint);
    }

    public function test_arrival_and_prescription_forms_can_be_saved_as_templates(): void
    {
        $admin = User::factory()->create(['roles' => [UserRole::Admin]]);
        $visit = $this->visit($admin);
        $this->actingAs($admin);

        Livewire::test(EditVisit::class, ['record' => $visit->id])
            ->fillForm([
                'save_arrival_template' => true,
                'arrival_template_name' => 'Planinis',
                'help_type' => 'planned',
                'event_class' => 'virtual',
                'save_prescription_template' => true,
                'prescription_template_name' => 'Skalavimas',
                'prescription_name' => 'Chlorheksidino tirpalas',
                'prescription_type' => 'kp',
                'prescription_substance' => 'Chlorheksidinas',
                'prescription_dosage' => 'Skalauti 2 kartus per dieną',
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $arrival = ArrivalTemplate::query()->where('name', 'Planinis')->first();
        $prescription = PrescriptionTemplate::query()->where('name', 'Skalavimas')->first();

        $this->assertNotNull($arrival);
        $this->assertSame('planned', $arrival->help_type);
        $this->assertSame('virtual', $arrival->event_class);
        $this->assertNotNull($prescription);
        $this->assertSame('kp', $prescription->type);
        $this->assertSame('Chlorheksidinas', $prescription->substance);
        $this->assertSame('Skalauti 2 kartus per dieną', $prescription->dosage);

        $visit->refresh();
        $this->assertSame('Chlorheksidino tirpalas', $visit->prescription_name);
        $this->assertSame('kp', $visit->prescription_type);
    }

    public function test_the_visit_window_saves_a_template_and_clears_the_box(): void
    {
        $admin = User::factory()->create(['roles' => [UserRole::Admin]]);
        $visit = $this->visit($admin);
        $this->actingAs($admin);

        Livewire::test(Calendar::class)
            ->mountAction('editVisit', ['visit' => $visit->id])
            ->assertMountedActionModalSee('Išsaugoti kaip šabloną')
            ->fillForm([
                'save_diagnosis_template' => true,
                'diagnosis_template_name' => 'Kariesas',
                'diagnosis_code' => 'K02.1',
                'diagnosis_type' => 'primary',
                'diagnosis_status' => '55561003',
                'diagnosis_verification' => 'confirmed',
                'diagnosis_notes' => 'Kandžio kariesas.',
                'diagnosis_complaint' => 'Skauda kandį.',
                'diagnosis_anamnesis' => 'Vakar.',
                'diagnosis_objective' => 'Ertmė emalyje.',
                'diagnosis_treatment' => 'Plomba.',
                'diagnosis_recommendations' => 'Kontrolė.',
            ])
            ->callMountedAction()
            ->assertHasNoFormErrors()
            ->assertSchemaStateSet([
                'save_diagnosis_template' => false,
                'diagnosis_template_name' => null,
                'diagnosis_notes' => 'Kandžio kariesas.',
            ]);

        $this->assertDatabaseHas('diagnosis_templates', [
            'name' => 'Kariesas',
            'code' => 'K02.1',
            'notes' => 'Kandžio kariesas.',
        ]);
        $this->assertSame('Kandžio kariesas.', $visit->refresh()->diagnosis_notes);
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
