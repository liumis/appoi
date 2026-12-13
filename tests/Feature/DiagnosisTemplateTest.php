<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Filament\Resources\DiagnosisTemplates\DiagnosisTemplateResource;
use App\Filament\Resources\DiagnosisTemplates\Pages\CreateDiagnosisTemplate;
use App\Filament\Resources\DiagnosisTemplates\Pages\EditDiagnosisTemplate;
use App\Filament\Resources\DiagnosisTemplates\Pages\ListDiagnosisTemplates;
use App\Models\DiagnosisTemplate;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class DiagnosisTemplateTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_diagnosis_template_can_be_created_edited_and_deleted(): void
    {
        $admin = User::factory()->create(['roles' => [UserRole::Admin]]);
        $this->actingAs($admin);

        Livewire::test(CreateDiagnosisTemplate::class)
            ->fillForm([
                'name' => 'Dentino ėduonis',
                'notes' => 'Kariesas 36 dantyje.',
            ])
            ->call('create')
            ->assertHasFormErrors([
                'code' => 'required',
                'type' => 'required',
                'status' => 'required',
                'verification' => 'required',
                'complaint' => 'required',
                'anamnesis' => 'required',
                'objective' => 'required',
                'treatment' => 'required',
                'recommendations' => 'required',
            ]);

        Livewire::test(CreateDiagnosisTemplate::class)
            ->fillForm([
                'name' => 'Dentino ėduonis',
                'code' => 'K02.1',
                'type' => 'primary',
                'status' => '413322009',
                'verification' => 'confirmed',
            ])
            ->call('create')
            ->assertHasFormErrors(['circumstances' => 'required']);

        Livewire::test(CreateDiagnosisTemplate::class)
            ->fillForm([
                'name' => 'Dentino ėduonis',
                'code' => 'K02.1',
                'type' => 'primary',
                'status' => '55561003',
                'verification' => 'confirmed',
                'severity' => '6736007',
                'notes' => 'Kariesas 36 dantyje.',
                'circumstances' => 'Pacientas sutiko gydyti.',
                'complaint' => 'Skauda 36 dantį.',
                'anamnesis' => 'Skausmas tris dienas.',
                'objective' => 'Gili kariozinė ertmė.',
                'treatment' => 'Plomba.',
                'recommendations' => 'Kontrolė po savaitės.',
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $template = DiagnosisTemplate::query()->where('name', 'Dentino ėduonis')->first();

        $this->assertNotNull($template);
        $this->assertSame('K02.1', $template->code);
        $this->assertSame('primary', $template->type);
        $this->assertSame('55561003', $template->status);
        $this->assertSame('confirmed', $template->verification);
        $this->assertSame('6736007', $template->severity);
        $this->assertSame('Kariesas 36 dantyje.', $template->notes);
        $this->assertSame('Pacientas sutiko gydyti.', $template->circumstances);
        $this->assertSame('Skauda 36 dantį.', $template->complaint);
        $this->assertSame('Gili kariozinė ertmė.', $template->objective);
        $this->assertSame('Kontrolė po savaitės.', $template->recommendations);
        $this->assertSame('Šablonai', DiagnosisTemplateResource::getNavigationGroup());

        Livewire::test(ListDiagnosisTemplates::class)
            ->assertSee('Dentino ėduonis')
            ->assertSee('Kariesas 36 dantyje.')
            ->assertSee('Pacientas sutiko gydyti.');

        Livewire::test(EditDiagnosisTemplate::class, ['record' => $template->getRouteKey()])
            ->fillForm([
                'name' => 'Kariesas',
                'notes' => 'Atnaujintas aprašymas.',
                'circumstances' => '',
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $template->refresh();
        $this->assertSame('Kariesas', $template->name);
        $this->assertSame('Atnaujintas aprašymas.', $template->notes);
        $this->assertTrue(blank($template->circumstances));

        Livewire::test(ListDiagnosisTemplates::class)
            ->callTableAction('delete', $template);

        $this->assertNull(DiagnosisTemplate::query()->find($template->id));
    }
}
