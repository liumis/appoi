<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Filament\Resources\Visits\Pages\EditVisit;
use App\Models\Customer;
use App\Models\DiagnosisTemplate;
use App\Models\PrescriptionTemplate;
use App\Models\ReferralTemplate;
use App\Models\User;
use App\Models\Visit;
use App\Models\VisitDescription;
use App\Models\VisitType;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class VisitTemplateFillTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_template_fills_the_esveikata_tabs_and_can_be_edited(): void
    {
        $admin = User::factory()->create(['roles' => [UserRole::Admin]]);
        $doctor = User::factory()->create(['roles' => [UserRole::Doctor]]);
        $cabinet = User::factory()->create(['roles' => [UserRole::Room]]);
        $customer = Customer::query()->create([
            'name' => 'Asta',
            'surname' => 'Testiene',
            'birthdate' => '2015-01-01',
        ]);
        $type = VisitType::query()->create(['name' => 'Gydymas', 'color' => '#336699', 'default_time' => 30]);
        $visit = Visit::query()->create([
            'author_id' => $admin->id,
            'doctor_id' => $doctor->id,
            'cabinet_id' => $cabinet->id,
            'customer_id' => $customer->id,
            'visit_type_id' => $type->id,
            'visit_starts' => '2026-11-23 10:00:00',
            'visit_ends' => '2026-11-23 10:30:00',
            'e025_complaint' => 'Skauda dantį.',
            'e025_anamnesis' => 'Vakar.',
        ]);
        $description = VisitDescription::query()->create([
            'name' => 'Higiena',
            'complaint' => 'Kraujuoja dantenos.',
            'treatment' => 'Atlikta profesionali burnos higiena.',
        ]);
        $diagnosis = DiagnosisTemplate::query()->create([
            'name' => 'Kariesas',
            'code' => 'K02.1',
            'type' => 'primary',
            'status' => '55561003',
            'verification' => 'confirmed',
            'severity' => '6736007',
            'notes' => 'Kariesas kramtomajame paviršiuje.',
            'circumstances' => 'Defektas atstatytas.',
            'complaint' => 'Skauda kramtant.',
            'anamnesis' => 'Porą dienų.',
            'objective' => 'Ertmė kramtomajame paviršiuje.',
            'treatment' => 'Atstatytas defektas.',
            'recommendations' => 'Kontrolė po pusės metų.',
        ]);
        $referral = ReferralTemplate::query()->create([
            'name' => 'Chirurgui',
            'type' => '226102',
            'note' => 'Prašau įvertinti protinius dantis.',
            'complaint' => 'Skauda protinį dantį.',
            'anamnesis' => 'Tinimas dvi dienas.',
            'objective' => 'Dalimis išdygęs 38.',
            'treatment' => 'Paskirtas skalavimas.',
        ]);
        $prescription = PrescriptionTemplate::query()->create([
            'type' => 'kp',
            'name' => 'Chlorheksidinas',
            'substance' => 'Chlorheksidinas',
            'strength' => '0,12 %',
            'form' => 'Tirpalas',
            'making' => null,
            'dosage' => 'Skalauti 2 kartus per dieną.',
        ]);

        $this->actingAs($admin);

        Livewire::test(EditVisit::class, ['record' => $visit->id])
            ->assertSeeInOrder([
                'Vizitas',
                'Atvykimas',
                'Aprašymas',
                'Diagnozė',
                'Siuntimas',
                'Receptas',
                'Paslaugos',
                'Priminimas',
                'Dantų patikra',
            ])
            ->assertSee('data-espbi', false)
            ->assertSee('Šablonas')
            ->assertSee('Pildyti ranka')
            ->fillForm([
                'e025_template' => $description->id,
                'diagnosis_template' => $diagnosis->id,
                'referral_template' => $referral->id,
                'prescription_template' => $prescription->id,
            ])
            ->assertSchemaStateSet([
                'e025_complaint' => 'Kraujuoja dantenos.',
                'e025_anamnesis' => 'Vakar.',
                'e025_treatment' => 'Atlikta profesionali burnos higiena.',
                'diagnosis_code' => 'K02.1',
                'diagnosis_type' => 'primary',
                'diagnosis_status' => '55561003',
                'diagnosis_verification' => 'confirmed',
                'diagnosis_severity' => '6736007',
                'diagnosis_notes' => 'Kariesas kramtomajame paviršiuje.',
                'diagnosis_circumstances' => 'Defektas atstatytas.',
                'diagnosis_complaint' => 'Skauda kramtant.',
                'diagnosis_anamnesis' => 'Porą dienų.',
                'diagnosis_objective' => 'Ertmė kramtomajame paviršiuje.',
                'diagnosis_treatment' => 'Atstatytas defektas.',
                'diagnosis_recommendations' => 'Kontrolė po pusės metų.',
                'referral_type' => '226102',
                'referral_note' => 'Prašau įvertinti protinius dantis.',
                'referral_complaint' => 'Skauda protinį dantį.',
                'referral_anamnesis' => 'Tinimas dvi dienas.',
                'referral_objective' => 'Dalimis išdygęs 38.',
                'referral_treatment' => 'Paskirtas skalavimas.',
                'prescription_name' => 'Chlorheksidinas',
                'prescription_type' => 'kp',
                'prescription_dosage' => 'Skalauti 2 kartus per dieną.',
                'prescription_making' => null,
            ])
            ->fillForm([
                'e025_treatment' => 'Higiena ir poliravimas.',
                'prescription_dosage' => 'Skalauti 1 kartą per dieną.',
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $visit->refresh();

        $this->assertSame('Kraujuoja dantenos.', $visit->e025_complaint);
        $this->assertSame('Vakar.', $visit->e025_anamnesis);
        $this->assertSame('Higiena ir poliravimas.', $visit->e025_treatment);
        $this->assertSame('K02.1', $visit->diagnosis_code);
        $this->assertSame('primary', $visit->diagnosis_type);
        $this->assertSame('55561003', $visit->diagnosis_status);
        $this->assertSame('confirmed', $visit->diagnosis_verification);
        $this->assertSame('6736007', $visit->diagnosis_severity);
        $this->assertSame('Kariesas kramtomajame paviršiuje.', $visit->diagnosis_notes);
        $this->assertSame('Defektas atstatytas.', $visit->diagnosis_circumstances);
        $this->assertSame('Skauda kramtant.', $visit->diagnosis_complaint);
        $this->assertSame('Ertmė kramtomajame paviršiuje.', $visit->diagnosis_objective);
        $this->assertSame('Kontrolė po pusės metų.', $visit->diagnosis_recommendations);
        $this->assertSame('226102', $visit->referral_type);
        $this->assertSame('Prašau įvertinti protinius dantis.', $visit->referral_note);
        $this->assertSame('Skauda protinį dantį.', $visit->referral_complaint);
        $this->assertSame('Tinimas dvi dienas.', $visit->referral_anamnesis);
        $this->assertSame('Dalimis išdygęs 38.', $visit->referral_objective);
        $this->assertSame('Paskirtas skalavimas.', $visit->referral_treatment);
        $this->assertSame('Chlorheksidinas', $visit->prescription_name);
        $this->assertSame('kp', $visit->prescription_type);
        $this->assertSame('Skalauti 1 kartą per dieną.', $visit->prescription_dosage);
        $this->assertNull($visit->prescription_making);
    }
}
