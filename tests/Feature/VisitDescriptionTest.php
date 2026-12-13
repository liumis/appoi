<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Filament\Resources\VisitDescriptions\Pages\CreateVisitDescription;
use App\Filament\Resources\VisitDescriptions\Pages\EditVisitDescription;
use App\Filament\Resources\VisitDescriptions\Pages\ListVisitDescriptions;
use App\Filament\Resources\VisitDescriptions\VisitDescriptionResource;
use App\Models\User;
use App\Models\VisitDescription;
use Filament\Actions\DeleteAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class VisitDescriptionTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_visit_description_can_be_created_edited_and_deleted(): void
    {
        $admin = User::factory()->create(['roles' => [UserRole::Admin]]);
        $this->actingAs($admin);

        Livewire::test(CreateVisitDescription::class)
            ->fillForm([
                'name' => 'Higiena',
                'complaint' => 'Skauda dantį.',
                'treatment' => 'Atlikta profesionali burnos higiena.',
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $description = VisitDescription::query()->where('name', 'Higiena')->first();

        $this->assertNotNull($description);
        $this->assertSame('Skauda dantį.', $description->complaint);
        $this->assertSame('Atlikta profesionali burnos higiena.', $description->treatment);

        $this->assertSame('Šablonai', VisitDescriptionResource::getNavigationGroup());

        Livewire::test(ListVisitDescriptions::class)
            ->assertSee('Higiena')
            ->assertSee('Atlikta profesionali burnos higiena.')
            ->assertSee('Nusiskundimai')
            ->assertSee('template-summary')
            ->assertTableActionExists('delete', fn (DeleteAction $action): bool => $action->getModalHeading() === 'Ištrinti šabloną?'
                && $action->getModalDescription() === 'Šablonas bus pašalintas ir nebegalės būti parinktas.'
                && $action->isIconButton());

        Livewire::test(EditVisitDescription::class, ['record' => $description->getRouteKey()])
            ->assertSee('Anamnezė')
            ->assertSee('Taikytas gydymas')
            ->fillForm([
                'name' => 'Burnos higiena',
                'treatment' => 'Nuvalytos apnašos ir akmenys.',
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $description->refresh();
        $this->assertSame('Burnos higiena', $description->name);
        $this->assertSame('Skauda dantį.', $description->complaint);
        $this->assertSame('Nuvalytos apnašos ir akmenys.', $description->treatment);

        Livewire::test(ListVisitDescriptions::class)
            ->callTableAction('delete', $description);

        $this->assertNull(VisitDescription::query()->find($description->id));
    }
}
