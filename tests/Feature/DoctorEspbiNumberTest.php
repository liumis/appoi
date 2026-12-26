<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Filament\Resources\Users\Pages\CreateUser;
use App\Filament\Resources\Users\Pages\EditUser;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class DoctorEspbiNumberTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_doctor_can_save_an_espbi_number(): void
    {
        $admin = User::factory()->create([
            'username' => 'espbiadmin',
            'status' => UserStatus::Active,
            'roles' => [UserRole::Admin],
        ]);
        $doctor = User::factory()->create([
            'username' => 'espbidoctor',
            'email' => 'espbidoctor@appoi.test',
            'status' => UserStatus::Active,
            'roles' => [UserRole::Doctor],
        ]);

        $this->actingAs($admin);

        Livewire::test(EditUser::class, ['record' => $doctor->getRouteKey()])
            ->assertFormFieldVisible('espbi_enabled')
            ->assertFormFieldVisible('espbi_practitioner_id')
            ->assertDontSee('ESPBI PIN')
            ->fillForm(['espbi_practitioner_id' => '5151904179'])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame('5151904179', $doctor->refresh()->espbi_practitioner_id);
    }

    public function test_other_roles_do_not_see_or_clear_the_espbi_number(): void
    {
        $admin = User::factory()->create([
            'username' => 'espbiadmin2',
            'status' => UserStatus::Active,
            'roles' => [UserRole::Admin],
        ]);
        $registrator = User::factory()->create([
            'username' => 'espbireg',
            'email' => 'espbireg@appoi.test',
            'status' => UserStatus::Active,
            'roles' => [UserRole::Registrator],
            'espbi_practitioner_id' => '5151904179',
        ]);

        $this->actingAs($admin);

        Livewire::test(EditUser::class, ['record' => $registrator->getRouteKey()])
            ->assertFormFieldHidden('espbi_practitioner_id')
            ->assertDontSee('ESPBI PIN')
            ->fillForm(['phone' => '+37060000001'])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame('5151904179', $registrator->refresh()->espbi_practitioner_id);
    }

    public function test_removing_the_doctor_role_turns_espbi_off(): void
    {
        $admin = User::factory()->create(['roles' => [UserRole::Admin]]);
        $doctor = User::factory()->create([
            'username' => 'espbipin',
            'roles' => [UserRole::Doctor],
            'espbi_enabled' => true,
            'espbi_practitioner_id' => '5151904179',
        ]);
        $this->actingAs($admin);

        Livewire::test(EditUser::class, ['record' => $doctor->getRouteKey()])
            ->assertDontSee('ESPBI PIN')
            ->set('data.roles', [UserRole::Registrator->value])
            ->call('save')
            ->assertHasNoFormErrors();

        $doctor->refresh();
        $this->assertFalse($doctor->espbi_enabled);
        $this->assertSame('5151904179', $doctor->espbi_practitioner_id);
    }

    public function test_a_new_doctor_can_be_created_without_a_pin(): void
    {
        $admin = User::factory()->create(['roles' => [UserRole::Admin]]);
        $this->actingAs($admin);

        Livewire::test(CreateUser::class)
            ->assertDontSee('ESPBI PIN')
            ->fillForm([
                'username' => 'naujasgyd',
                'email' => 'naujasgyd@appoi.test',
                'name' => 'Naujas',
                'status' => UserStatus::Active->value,
                'roles' => [UserRole::Doctor->value],
                'password' => 'password1',
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $doctor = User::query()->where('username', 'naujasgyd')->first();
        $this->assertNotNull($doctor);
        $this->assertFalse(array_key_exists('espbi_pin', $doctor->getAttributes()));
    }
}
