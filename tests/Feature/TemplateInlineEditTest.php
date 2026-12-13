<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Filament\Resources\DiagnosisTemplates\Pages\ListDiagnosisTemplates;
use App\Filament\Resources\PrescriptionTemplates\Pages\ListPrescriptionTemplates;
use App\Filament\Resources\ReferralTemplates\Pages\ListReferralTemplates;
use App\Filament\Resources\VisitDescriptions\Pages\ListVisitDescriptions;
use App\Models\DiagnosisTemplate;
use App\Models\PrescriptionTemplate;
use App\Models\ReferralTemplate;
use App\Models\User;
use App\Models\VisitDescription;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class TemplateInlineEditTest extends TestCase
{
    use RefreshDatabase;

    public function test_template_cells_can_be_edited_in_the_table(): void
    {
        $admin = User::factory()->create(['roles' => [UserRole::Admin]]);
        $description = VisitDescription::query()->create([
            'name' => 'Higiena',
            'treatment' => 'Trumpas tekstas.',
        ]);
        $diagnosis = DiagnosisTemplate::query()->create([
            'name' => 'Kariesas',
            'notes' => 'Senas aprašymas.',
            'circumstances' => 'Senos aplinkybės.',
        ]);
        $referral = ReferralTemplate::query()->create([
            'name' => 'Chirurgui',
            'note' => 'Sena pastaba.',
        ]);
        $prescription = PrescriptionTemplate::query()->create([
            'type' => 'kp',
            'name' => 'Chlorheksidinas',
            'dosage' => 'Skalauti.',
        ]);

        $this->actingAs($admin);

        Livewire::test(ListVisitDescriptions::class)
            ->assertSee('Dukart spustelėkite, kad pakeistumėte')
            ->call('saveTemplateCell', $description->id, 'name', 'Burnos higiena')
            ->call('saveTemplateCell', $description->id, 'treatment', 'Naujas aprašymas.')
            ->assertOk();

        Livewire::test(ListDiagnosisTemplates::class)
            ->call('saveTemplateCell', $diagnosis->id, 'notes', 'Naujas aprašymas.')
            ->call('saveTemplateCell', $diagnosis->id, 'circumstances', '')
            ->assertOk();

        Livewire::test(ListReferralTemplates::class)
            ->call('saveTemplateCell', $referral->id, 'note', 'Nauja pastaba.')
            ->assertOk();

        Livewire::test(ListPrescriptionTemplates::class)
            ->assertSee('Kitas produktas')
            ->call('saveTemplateCell', $prescription->id, 'type', 'mp')
            ->call('saveTemplateCell', $prescription->id, 'dosage', '1 tabletė.')
            ->assertOk();

        $this->assertSame('Burnos higiena', $description->refresh()->name);
        $this->assertSame('Naujas aprašymas.', $description->treatment);
        $this->assertSame('Naujas aprašymas.', $diagnosis->refresh()->notes);
        $this->assertNull($diagnosis->circumstances);
        $this->assertSame('Nauja pastaba.', $referral->refresh()->note);
        $this->assertSame('mp', $prescription->refresh()->type);
        $this->assertSame('1 tabletė.', $prescription->dosage);
    }

    public function test_invalid_template_cells_are_rejected(): void
    {
        $admin = User::factory()->create(['roles' => [UserRole::Admin]]);
        $description = VisitDescription::query()->create([
            'name' => 'Higiena',
            'treatment' => 'Trumpas tekstas.',
        ]);
        $referral = ReferralTemplate::query()->create([
            'name' => 'Chirurgui',
            'note' => 'Sena pastaba.',
        ]);
        $prescription = PrescriptionTemplate::query()->create([
            'type' => 'kp',
            'name' => 'Chlorheksidinas',
            'dosage' => 'Skalauti.',
        ]);

        $this->actingAs($admin);

        Livewire::test(ListVisitDescriptions::class)
            ->call('saveTemplateCell', $description->id, 'name', '')
            ->call('saveTemplateCell', $description->id, 'secret', 'x')
            ->assertOk();

        Livewire::test(ListReferralTemplates::class)
            ->call('saveTemplateCell', $referral->id, 'note', '   ')
            ->assertOk();

        Livewire::test(ListPrescriptionTemplates::class)
            ->call('saveTemplateCell', $prescription->id, 'type', 'neegzistuoja')
            ->call('saveTemplateCell', $prescription->id, 'dosage', '')
            ->assertOk();

        $this->assertSame('Higiena', $description->refresh()->name);
        $this->assertSame('Sena pastaba.', $referral->refresh()->note);
        $this->assertSame('kp', $prescription->refresh()->type);
        $this->assertSame('Skalauti.', $prescription->dosage);
    }
}
