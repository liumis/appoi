<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Filament\Resources\Users\Pages\ListUsers;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class UserInlineEditTest extends TestCase
{
    use RefreshDatabase;

    public function test_double_click_cell_saves_user_fields(): void
    {
        $admin = User::factory()->create([
            'status' => UserStatus::Active,
            'roles' => [UserRole::Admin],
        ]);
        $user = User::factory()->create([
            'username' => 'agne',
            'name' => 'Agne',
            'surname' => 'Sena',
            'email' => 'agne@example.test',
            'phone' => '+37060000001',
            'position' => 'Gydytoja',
            'roles' => [UserRole::Doctor],
        ]);

        $this->actingAs($admin);

        Livewire::test(ListUsers::class)
            ->call('saveUserCell', $user->id, 'username', 'agne-n')
            ->call('saveUserCell', $user->id, 'name', 'Agnė')
            ->call('saveUserCell', $user->id, 'surname', 'Naujienė')
            ->call('saveUserCell', $user->id, 'email', 'nauja@example.test')
            ->call('saveUserCell', $user->id, 'phone', '+37060000099')
            ->call('saveUserCell', $user->id, 'position', '  ')
            ->assertOk();

        $user->refresh();

        $this->assertSame('agne-n', $user->username);
        $this->assertSame('Agnė', $user->name);
        $this->assertSame('Naujienė', $user->surname);
        $this->assertSame('nauja@example.test', $user->email);
        $this->assertSame('+37060000099', $user->phone);
        $this->assertNull($user->position);
    }

    public function test_double_click_saves_two_factor_allowed_ips_and_the_espbi_number(): void
    {
        $admin = User::factory()->create([
            'status' => UserStatus::Active,
            'roles' => [UserRole::Admin],
        ]);
        $user = User::factory()->create([
            'email' => 'kabinetas@example.test',
            'has_email_authentication' => false,
            'allowed_ips' => ['203.0.113.10'],
            'espbi_practitioner_id' => null,
            'roles' => [UserRole::Room],
        ]);

        $this->actingAs($admin);

        Livewire::test(ListUsers::class)
            ->assertSee('Dukart spustelėkite, kad pakeistumėte')
            ->call('saveUserCell', $user->id, 'has_email_authentication', true)
            ->call('saveUserCell', $user->id, 'allowed_ips', '203.0.113.10, 198.51.100.8')
            ->call('saveUserCell', $user->id, 'espbi_practitioner_id', '5151904179')
            ->assertOk();

        $user->refresh();

        $this->assertTrue($user->has_email_authentication);
        $this->assertSame(['203.0.113.10', '198.51.100.8'], $user->allowed_ips);
        $this->assertSame('5151904179', $user->espbi_practitioner_id);

        Livewire::test(ListUsers::class)
            ->call('saveUserCell', $user->id, 'allowed_ips', 'ne-ip')
            ->call('saveUserCell', $user->id, 'espbi_practitioner_id', 'ABC')
            ->assertOk();

        $user->refresh();

        $this->assertSame(['203.0.113.10', '198.51.100.8'], $user->allowed_ips);
        $this->assertSame('5151904179', $user->espbi_practitioner_id);

        Livewire::test(ListUsers::class)
            ->call('saveUserCell', $user->id, 'has_email_authentication', false)
            ->call('saveUserCell', $user->id, 'allowed_ips', '')
            ->call('saveUserCell', $user->id, 'espbi_practitioner_id', '')
            ->assertOk();

        $user->refresh();

        $this->assertFalse($user->has_email_authentication);
        $this->assertNull($user->allowed_ips);
        $this->assertNull($user->espbi_practitioner_id);
    }

    public function test_invalid_user_cell_is_rejected(): void
    {
        $admin = User::factory()->create([
            'status' => UserStatus::Active,
            'roles' => [UserRole::Admin],
            'email' => 'admin@example.test',
            'username' => 'admin',
        ]);
        $user = User::factory()->create([
            'username' => 'agne',
            'name' => 'Agne',
            'email' => 'agne@example.test',
            'roles' => [UserRole::Doctor],
        ]);

        $this->actingAs($admin);

        Livewire::test(ListUsers::class)
            ->call('saveUserCell', $user->id, 'name', '')
            ->call('saveUserCell', $user->id, 'email', 'ne-el-pastas')
            ->call('saveUserCell', $user->id, 'email', 'admin@example.test')
            ->call('saveUserCell', $user->id, 'username', 'admin')
            ->call('saveUserCell', $user->id, 'password', 'secret')
            ->assertOk();

        $user->refresh();

        $this->assertSame('Agne', $user->name);
        $this->assertSame('agne@example.test', $user->email);
        $this->assertSame('agne', $user->username);
    }

    public function test_double_click_changes_status_but_not_your_own(): void
    {
        $manager = User::factory()->create([
            'status' => UserStatus::Active,
            'roles' => [UserRole::Manager],
            'username' => 'vadovas',
        ]);
        $user = User::factory()->create([
            'status' => UserStatus::Active,
            'roles' => [UserRole::Doctor],
            'username' => 'gydytojas',
        ]);

        $this->actingAs($manager);

        Livewire::test(ListUsers::class)
            ->assertSee('Aktyvus')
            ->assertSee('Išjungtas')
            ->assertSee('Archyvuotas')
            ->call('saveUserCell', $user->id, 'status', UserStatus::Disabled->value)
            ->call('saveUserCell', $user->id, 'status', 'nera')
            ->call('saveUserCell', $manager->id, 'status', UserStatus::Archived->value)
            ->assertOk();

        $this->assertSame(UserStatus::Disabled, $user->refresh()->status);
        $this->assertSame(UserStatus::Active, $manager->refresh()->status);
    }
}
