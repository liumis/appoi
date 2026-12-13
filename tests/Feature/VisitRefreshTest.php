<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Filament\Pages\Calendar;
use App\Models\Customer;
use App\Models\User;
use App\Models\Visit;
use App\Models\VisitDescription;
use App\Models\VisitType;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class VisitRefreshTest extends TestCase
{
    use RefreshDatabase;

    public function test_refresh_reloads_the_open_visit_without_saving_or_closing_it(): void
    {
        $admin = User::factory()->create(['roles' => [UserRole::Admin]]);
        $doctor = User::factory()->create(['roles' => [UserRole::Doctor]]);
        $cabinet = User::factory()->create(['roles' => [UserRole::Room]]);
        $customer = Customer::query()->create([
            'name' => 'Asta',
            'surname' => 'Testiene',
            'reminder' => 'senas priminimas',
        ]);
        $type = VisitType::query()->create(['name' => 'Atspaudas', 'color' => '#336699', 'default_time' => 30]);
        $visit = Visit::query()->create([
            'author_id' => $admin->id,
            'doctor_id' => $doctor->id,
            'cabinet_id' => $cabinet->id,
            'customer_id' => $customer->id,
            'visit_type_id' => $type->id,
            'visit_starts' => '2026-11-19 15:00:00',
            'visit_ends' => '2026-11-19 17:30:00',
            'comment' => 'senas komentaras',
            'e025_complaint' => 'senas skundas',
        ]);

        $this->actingAs($admin);

        $component = Livewire::test(Calendar::class)
            ->mountAction('editVisit', ['visit' => $visit->id])
            ->assertMountedActionModalSee('Atnaujinti')
            ->fillForm([
                'comment' => 'vietinis juodraštis',
                'e025_complaint' => 'vietinis skundas',
                'save_e025_template' => true,
                'e025_template_name' => 'Juodraštis',
            ]);

        $visit->update([
            'comment' => 'gydytojo komentaras',
            'e025_complaint' => 'gydytojo skundas',
        ]);
        $customer->update(['reminder' => 'naujas priminimas']);
        $savedAt = $visit->fresh()->updated_at->format('Y-m-d H:i:s');

        $component
            ->mountAction('refreshVisit')
            ->assertActionMounted('editVisit')
            ->assertNotified('Duomenys perkrauti')
            ->assertSchemaStateSet([
                'comment' => 'gydytojo komentaras',
                'e025_complaint' => 'gydytojo skundas',
                'reminder' => 'naujas priminimas',
                'save_e025_template' => false,
                'e025_template_name' => null,
            ]);

        $visit->refresh();
        $this->assertSame('gydytojo komentaras', $visit->comment);
        $this->assertSame($savedAt, $visit->updated_at->format('Y-m-d H:i:s'));
        $this->assertSame(0, VisitDescription::query()->count());
    }
}
