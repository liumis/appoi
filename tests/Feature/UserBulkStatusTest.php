<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Filament\Resources\Users\Pages\ListUsers;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class UserBulkStatusTest extends TestCase
{
    use RefreshDatabase;

    public function test_selected_users_can_change_status_together(): void
    {
        $admin = User::factory()->create(['roles' => [UserRole::Admin]]);
        $active = User::factory()->create(['status' => UserStatus::Active, 'roles' => [UserRole::Doctor]]);
        $disabled = User::factory()->create(['status' => UserStatus::Disabled, 'roles' => [UserRole::Doctor]]);

        $this->actingAs($admin);

        Livewire::test(ListUsers::class)
            ->callTableBulkAction('changeStatus', [$active, $disabled, $admin], [
                'status' => UserStatus::Archived->value,
            ])
            ->assertNotified();

        $this->assertSame(UserStatus::Archived, $active->refresh()->status);
        $this->assertSame(UserStatus::Archived, $disabled->refresh()->status);
        $this->assertSame(UserStatus::Active, $admin->refresh()->status);
    }

    public function test_archived_users_stay_hidden_until_the_checkbox_is_checked(): void
    {
        $admin = User::factory()->create(['roles' => [UserRole::Admin], 'username' => 'adminas']);
        $archived = User::factory()->create([
            'username' => 'aivaras',
            'name' => 'Aivaras',
            'status' => UserStatus::Archived,
            'roles' => [UserRole::Doctor],
        ]);
        $disabled = User::factory()->create([
            'username' => 'isjungtas',
            'status' => UserStatus::Disabled,
            'roles' => [UserRole::Doctor],
        ]);

        $this->actingAs($admin);

        Livewire::test(ListUsers::class)
            ->assertSee('Rodyti archyvuotus')
            ->assertSee('isjungtas')
            ->assertDontSee('aivaras')
            ->filterTable('show_archived', true)
            ->assertSee('aivaras')
            ->assertSee($archived->name);
    }
}
