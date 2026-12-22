<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Filament\Resources\Users\Pages\CreateUser;
use App\Filament\Resources\Users\Pages\EditUser;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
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
            ->assertFormFieldVisible('espbi_pin')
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
            ->assertFormFieldHidden('espbi_pin')
            ->fillForm(['phone' => '+37060000001'])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame('5151904179', $registrator->refresh()->espbi_practitioner_id);
    }

    public function test_a_doctor_pin_is_stored_hashed_and_a_blank_field_keeps_it(): void
    {
        $admin = User::factory()->create(['roles' => [UserRole::Admin]]);
        $doctor = User::factory()->create([
            'username' => 'espbipin2',
            'roles' => [UserRole::Doctor],
            'espbi_pin' => '0000',
        ]);
        $this->actingAs($admin);
        $previous = $doctor->refresh()->espbi_pin;

        Livewire::test(EditUser::class, ['record' => $doctor->getRouteKey()])
            ->assertDontSee($previous)
            ->set('data.espbi_pin', '1234')
            ->call('save')
            ->assertHasNoFormErrors();

        $updated = $doctor->refresh()->espbi_pin;
        $this->assertTrue(Hash::check('1234', (string) $updated));
        $this->assertNotSame('1234', $updated);
        $this->assertNotSame($previous, $updated);

        Livewire::test(EditUser::class, ['record' => $doctor->getRouteKey()])
            ->assertDontSee($updated)
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame($updated, $doctor->refresh()->espbi_pin);
        $this->assertTrue(Hash::check('1234', (string) $doctor->espbi_pin));
    }

    public function test_a_short_pin_is_rejected_and_removing_the_doctor_role_clears_it(): void
    {
        $admin = User::factory()->create(['roles' => [UserRole::Admin]]);
        $doctor = User::factory()->create([
            'username' => 'espbipin',
            'roles' => [UserRole::Doctor],
            'espbi_pin' => '0000',
            'espbi_practitioner_id' => '5151904179',
        ]);
        $this->actingAs($admin);
        $hash = $doctor->refresh()->espbi_pin;

        Livewire::test(EditUser::class, ['record' => $doctor->getRouteKey()])
            ->set('data.espbi_pin', '12')
            ->call('save')
            ->assertHasFormErrors(['espbi_pin']);

        $this->assertSame($hash, $doctor->refresh()->espbi_pin);

        Livewire::test(EditUser::class, ['record' => $doctor->getRouteKey()])
            ->set('data.roles', [UserRole::Registrator->value])
            ->call('save')
            ->assertHasNoFormErrors();

        $doctor->refresh();
        $this->assertNull($doctor->espbi_pin);
        $this->assertSame('5151904179', $doctor->espbi_practitioner_id);
    }

    public function test_a_new_doctor_can_be_created_with_a_pin(): void
    {
        $admin = User::factory()->create(['roles' => [UserRole::Admin]]);
        $this->actingAs($admin);

        Livewire::test(CreateUser::class)
            ->fillForm([
                'username' => 'naujasgyd',
                'email' => 'naujasgyd@appoi.test',
                'name' => 'Naujas',
                'status' => UserStatus::Active->value,
                'roles' => [UserRole::Doctor->value],
                'password' => 'password1',
                'espbi_pin' => '0000',
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $doctor = User::query()->where('username', 'naujasgyd')->first();
        $this->assertNotNull($doctor);
        $this->assertTrue(Hash::check('0000', (string) $doctor->espbi_pin));
        $this->assertNotSame('0000', $doctor->espbi_pin);
    }
}
