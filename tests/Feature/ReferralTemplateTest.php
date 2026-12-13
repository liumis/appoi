<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Filament\Resources\ReferralTemplates\Pages\CreateReferralTemplate;
use App\Filament\Resources\ReferralTemplates\Pages\EditReferralTemplate;
use App\Filament\Resources\ReferralTemplates\Pages\ListReferralTemplates;
use App\Filament\Resources\ReferralTemplates\ReferralTemplateResource;
use App\Models\ReferralTemplate;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class ReferralTemplateTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_referral_template_can_be_created_edited_and_deleted(): void
    {
        $admin = User::factory()->create(['roles' => [UserRole::Admin]]);
        $this->actingAs($admin);

        Livewire::test(CreateReferralTemplate::class)
            ->fillForm([
                'name' => 'Chirurgui',
                'note' => '',
            ])
            ->call('create')
            ->assertHasFormErrors([
                'type' => 'required',
                'note' => 'required',
                'complaint' => 'required',
                'anamnesis' => 'required',
                'objective' => 'required',
                'treatment' => 'required',
            ]);

        Livewire::test(CreateReferralTemplate::class)
            ->fillForm([
                'name' => 'Chirurgui',
                'type' => '226102',
                'note' => 'Konsultacija dėl 36 danties.',
                'complaint' => 'Skauda 36 dantį.',
                'anamnesis' => 'Skausmas tris dienas.',
                'objective' => 'Gili kariozinė ertmė.',
                'treatment' => 'Atverta pulpa.',
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $template = ReferralTemplate::query()->where('name', 'Chirurgui')->first();

        $this->assertNotNull($template);
        $this->assertSame('226102', $template->type);
        $this->assertSame('Konsultacija dėl 36 danties.', $template->note);
        $this->assertSame('Skauda 36 dantį.', $template->complaint);
        $this->assertSame('Skausmas tris dienas.', $template->anamnesis);
        $this->assertSame('Gili kariozinė ertmė.', $template->objective);
        $this->assertSame('Atverta pulpa.', $template->treatment);
        $this->assertSame('Šablonai', ReferralTemplateResource::getNavigationGroup());

        Livewire::test(ListReferralTemplates::class)
            ->assertSee('Chirurgui')
            ->assertSee('Konsultacija dėl 36 danties.');

        Livewire::test(EditReferralTemplate::class, ['record' => $template->getRouteKey()])
            ->fillForm([
                'name' => 'Burnos chirurgui',
                'note' => 'Šalinti 38 dantį.',
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $template->refresh();
        $this->assertSame('Burnos chirurgui', $template->name);
        $this->assertSame('Šalinti 38 dantį.', $template->note);

        Livewire::test(ListReferralTemplates::class)
            ->callTableAction('delete', $template);

        $this->assertNull(ReferralTemplate::query()->find($template->id));
    }
}
