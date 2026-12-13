<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Filament\Resources\VisitTypes\Pages\ListVisitTypes;
use App\Models\User;
use App\Models\VisitType;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class VisitTypeInlineEditTest extends TestCase
{
    use RefreshDatabase;

    public function test_double_click_cell_saves_visit_type_fields(): void
    {
        $user = User::factory()->create([
            'status' => UserStatus::Active,
            'roles' => [UserRole::Admin],
        ]);

        $type = VisitType::query()->create([
            'name' => 'Plombavimas',
            'color' => '#3a87ad',
            'default_time' => 30,
        ]);

        $this->actingAs($user);

        Livewire::test(ListVisitTypes::class)
            ->call('saveVisitTypeCell', $type->id, 'name', 'Balinimas')
            ->call('saveVisitTypeCell', $type->id, 'color', '#222222')
            ->call('saveVisitTypeCell', $type->id, 'default_time', 90)
            ->call('saveVisitTypeCell', $type->id, 'non_functional', true)
            ->assertOk();

        $type->refresh();

        $this->assertSame('Balinimas', $type->name);
        $this->assertSame('#222222', $type->color);
        $this->assertSame(90, $type->default_time);
        $this->assertTrue($type->non_functional);
    }

    public function test_invalid_visit_type_cell_is_rejected(): void
    {
        $user = User::factory()->create([
            'status' => UserStatus::Active,
            'roles' => [UserRole::Admin],
        ]);

        $type = VisitType::query()->create([
            'name' => 'Plombavimas',
            'color' => '#3a87ad',
            'default_time' => 30,
        ]);

        $this->actingAs($user);

        Livewire::test(ListVisitTypes::class)
            ->call('saveVisitTypeCell', $type->id, 'name', '')
            ->call('saveVisitTypeCell', $type->id, 'color', 'blue')
            ->call('saveVisitTypeCell', $type->id, 'default_time', 0)
            ->call('saveVisitTypeCell', $type->id, 'secret', 'x')
            ->assertOk();

        $type->refresh();

        $this->assertSame('Plombavimas', $type->name);
        $this->assertSame('#3a87ad', $type->color);
        $this->assertSame(30, $type->default_time);
    }
}
