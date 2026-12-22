<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Filament\Pages\Calendar;
use App\Filament\Pages\CompanySettings;
use App\Filament\Pages\UnsignedDocuments;
use App\Filament\Resources\ArrivalTemplates\ArrivalTemplateResource;
use App\Filament\Resources\Diagnoses\DiagnosisResource;
use App\Filament\Resources\Users\Pages\ListUsers;
use App\Filament\Resources\Visits\VisitResource;
use App\Models\CompanySetting;
use App\Models\Customer;
use App\Models\User;
use App\Models\Visit;
use App\Models\VisitType;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class EspbiToggleTest extends TestCase
{
    use RefreshDatabase;

    public function test_an_admin_can_turn_espbi_off(): void
    {
        $admin = User::factory()->create(['roles' => [UserRole::Admin]]);
        $doctor = User::factory()->create([
            'roles' => [UserRole::Doctor],
            'espbi_practitioner_id' => '1152960501',
            'username' => 'gydytojas',
        ]);
        $cabinet = User::factory()->create(['roles' => [UserRole::Room]]);
        $customer = Customer::query()->create([
            'name' => 'Asta',
            'surname' => 'Testiene',
        ]);
        $type = VisitType::query()->create(['name' => 'Atspaudas', 'color' => '#336699', 'default_time' => 30]);
        $visit = Visit::query()->create([
            'author_id' => $admin->id,
            'doctor_id' => $doctor->id,
            'cabinet_id' => $cabinet->id,
            'customer_id' => $customer->id,
            'visit_type_id' => $type->id,
            'visit_starts' => '2026-12-12 10:00:00',
            'visit_ends' => '2026-12-12 10:30:00',
            'referral_note' => 'Konsultacija',
        ]);

        $this->actingAs($admin);

        Livewire::test(CompanySettings::class)
            ->assertSet('data.espbi_enabled', true)
            ->fillForm(['espbi_enabled' => false])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertFalse(CompanySetting::query()->value('espbi_enabled'));
        $this->assertFalse(CompanySetting::espbiEnabled());
        $this->assertFalse(UnsignedDocuments::canAccess());
        $this->assertFalse(ArrivalTemplateResource::canAccess());
        $this->assertFalse(DiagnosisResource::canAccess());

        Livewire::test(Calendar::class)
            ->mountAction('editVisit', ['visit' => $visit->id])
            ->assertMountedActionModalDontSee('Atvykimas')
            ->assertMountedActionModalDontSee('Pasirašymas')
            ->assertMountedActionModalSee('Paslaugos')
            ->assertMountedActionModalSee('Priminimas');

        Livewire::test(ListUsers::class)->assertDontSee('ESPBI numeris');

        $this->get(route('espbi.sign.return', $visit))
            ->assertRedirect(VisitResource::getUrl('edit', ['record' => $visit]));

        $this->assertSame('Konsultacija', $visit->refresh()->referral_note);
    }

    public function test_espbi_tabs_follow_the_visit_doctor(): void
    {
        $admin = User::factory()->create(['roles' => [UserRole::Admin]]);
        $enabled = User::factory()->create([
            'roles' => [UserRole::Doctor],
            'espbi_enabled' => true,
        ]);
        $disabled = User::factory()->create([
            'roles' => [UserRole::Doctor],
            'espbi_enabled' => false,
        ]);
        $cabinet = User::factory()->create(['roles' => [UserRole::Room]]);
        $customer = Customer::query()->create(['name' => 'Asta', 'surname' => 'Testiene']);
        $type = VisitType::query()->create(['name' => 'Atspaudas', 'color' => '#336699', 'default_time' => 30]);
        $open = Visit::query()->create([
            'author_id' => $admin->id,
            'doctor_id' => $enabled->id,
            'cabinet_id' => $cabinet->id,
            'customer_id' => $customer->id,
            'visit_type_id' => $type->id,
            'visit_starts' => '2026-12-12 10:00:00',
            'visit_ends' => '2026-12-12 10:30:00',
        ]);
        $closed = Visit::query()->create([
            'author_id' => $admin->id,
            'doctor_id' => $disabled->id,
            'cabinet_id' => $cabinet->id,
            'customer_id' => $customer->id,
            'visit_type_id' => $type->id,
            'visit_starts' => '2026-12-12 11:00:00',
            'visit_ends' => '2026-12-12 11:30:00',
        ]);

        $this->actingAs($admin);

        Livewire::test(Calendar::class)
            ->mountAction('editVisit', ['visit' => $open->id])
            ->assertMountedActionModalSee('Atvykimas')
            ->assertMountedActionModalSee('Pasirašymas');

        Livewire::test(Calendar::class)
            ->mountAction('editVisit', ['visit' => $closed->id])
            ->assertMountedActionModalDontSee('Atvykimas')
            ->assertMountedActionModalDontSee('Pasirašymas')
            ->assertMountedActionModalSee('Paslaugos');

        $this->actingAs($disabled);

        $this->assertFalse(UnsignedDocuments::canAccess());
    }
}
