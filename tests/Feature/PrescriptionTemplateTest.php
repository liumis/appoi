<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Filament\Resources\PrescriptionTemplates\Pages\CreatePrescriptionTemplate;
use App\Filament\Resources\PrescriptionTemplates\Pages\EditPrescriptionTemplate;
use App\Filament\Resources\PrescriptionTemplates\Pages\ListPrescriptionTemplates;
use App\Filament\Resources\PrescriptionTemplates\PrescriptionTemplateResource;
use App\Models\PrescriptionTemplate;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class PrescriptionTemplateTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_prescription_template_can_be_created_edited_and_deleted(): void
    {
        $admin = User::factory()->create(['roles' => [UserRole::Admin]]);
        $this->actingAs($admin);

        Livewire::test(CreatePrescriptionTemplate::class)
            ->fillForm([
                'type' => 'kp',
                'name' => 'Chlorheksidino tirpalas',
                'dosage' => '',
            ])
            ->call('create')
            ->assertHasFormErrors(['dosage' => 'required']);

        Livewire::test(CreatePrescriptionTemplate::class)
            ->fillForm([
                'type' => 'kp',
                'name' => 'Chlorheksidino tirpalas',
                'substance' => 'Chlorheksidinas',
                'dosage' => 'Skalauti 2 kartus per dieną',
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $template = PrescriptionTemplate::query()->where('name', 'Chlorheksidino tirpalas')->first();

        $this->assertNotNull($template);
        $this->assertSame('kp', $template->type);
        $this->assertSame('Chlorheksidinas', $template->substance);
        $this->assertTrue(blank($template->strength));
        $this->assertSame('Skalauti 2 kartus per dieną', $template->dosage);
        $this->assertSame('Šablonai', PrescriptionTemplateResource::getNavigationGroup());

        Livewire::test(ListPrescriptionTemplates::class)
            ->assertSee('Chlorheksidino tirpalas')
            ->assertSee('Kitas produktas')
            ->assertSee('Skalauti 2 kartus per dieną');

        Livewire::test(EditPrescriptionTemplate::class, ['record' => $template->getRouteKey()])
            ->fillForm([
                'type' => 'mp',
                'name' => 'Vitaminas C',
                'dosage' => '1 tabletė per dieną',
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $template->refresh();
        $this->assertSame('mp', $template->type);
        $this->assertSame('Vitaminas C', $template->name);
        $this->assertSame('1 tabletė per dieną', $template->dosage);

        Livewire::test(ListPrescriptionTemplates::class)
            ->callTableAction('delete', $template);

        $this->assertNull(PrescriptionTemplate::query()->find($template->id));
    }
}
