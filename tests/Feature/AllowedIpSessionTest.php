<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Filament\Auth\Login;
use App\Filament\Pages\Calendar;
use App\Filament\Resources\Users\Pages\EditUser;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class AllowedIpSessionTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_user_without_allowed_ips_is_signed_out_after_one_day(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->withSession(['auth.login_at' => now()->subHours(25)->toIso8601String()])
            ->get('/admin')
            ->assertRedirect(Filament::getLoginUrl());

        $this->assertGuest();
    }

    public function test_allowed_ips_keep_the_session_for_a_year_from_that_address(): void
    {
        $user = User::factory()->create([
            'allowed_ips' => ['203.0.113.10'],
        ]);

        $this->fromIp('203.0.113.10')
            ->actingAs($user)
            ->withSession(['auth.login_at' => now()->subDays(364)->toIso8601String()])
            ->get('/admin')
            ->assertRedirect(Calendar::getUrl());

        $this->assertAuthenticatedAs($user);
    }

    public function test_an_ip_restricted_session_ends_after_365_days(): void
    {
        $user = User::factory()->create([
            'allowed_ips' => ['203.0.113.10'],
        ]);

        $this->fromIp('203.0.113.10')
            ->actingAs($user)
            ->withSession(['auth.login_at' => now()->subDays(366)->toIso8601String()])
            ->get('/admin')
            ->assertRedirect(Filament::getLoginUrl());

        $this->assertGuest();
    }

    public function test_a_custom_session_length_overrides_the_default(): void
    {
        $user = User::factory()->create(['session_days' => 7]);

        $this->actingAs($user)
            ->withSession(['auth.login_at' => now()->subDays(6)->toIso8601String()])
            ->get('/admin')
            ->assertRedirect(Calendar::getUrl());

        $this->assertAuthenticatedAs($user);

        $this->withSession(['auth.login_at' => now()->subDays(8)->toIso8601String()])
            ->get('/admin')
            ->assertRedirect(Filament::getLoginUrl());

        $this->assertGuest();
    }

    public function test_a_custom_session_length_can_shorten_an_ip_restricted_session(): void
    {
        $user = User::factory()->create([
            'allowed_ips' => ['203.0.113.10'],
            'session_days' => 30,
        ]);

        $this->assertSame(30, $user->sessionDays());

        $user->update(['session_days' => null]);

        $this->assertSame(365, $user->fresh()->sessionDays());
    }

    public function test_an_admin_sets_the_session_length_in_the_user_form(): void
    {
        $admin = User::factory()->create(['roles' => [UserRole::Admin]]);
        $doctor = User::factory()->create(['roles' => [UserRole::Doctor]]);

        $this->actingAs($admin);

        Livewire::test(EditUser::class, ['record' => $doctor->getKey()])
            ->fillForm(['session_days' => 400])
            ->call('save')
            ->assertHasFormErrors(['session_days'])
            ->fillForm(['session_days' => 14])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame(14, $doctor->fresh()->session_days);
    }

    public function test_an_ip_restricted_user_is_signed_out_from_another_address(): void
    {
        $user = User::factory()->create([
            'allowed_ips' => ['203.0.113.10'],
        ]);

        $this->fromIp('198.51.100.20')
            ->actingAs($user)
            ->withSession(['auth.login_at' => now()->toIso8601String()])
            ->get('/admin')
            ->assertRedirect(Filament::getLoginUrl());

        $this->assertGuest();
    }

    public function test_login_is_rejected_from_an_address_outside_the_list(): void
    {
        User::factory()->create([
            'email' => 'ip@appoi.test',
            'allowed_ips' => ['203.0.113.10'],
        ]);

        $component = Livewire::test(Login::class)
            ->fillForm([
                'email' => 'ip@appoi.test',
                'password' => 'password',
            ]);

        request()->server->set('REMOTE_ADDR', '198.51.100.20');

        try {
            $component->instance()->authenticate();
            $this->fail('Prisijungimas iš kito IP turėjo būti atmestas.');
        } catch (ValidationException $exception) {
            $this->assertSame(
                'Prisijungimas iš šio IP adreso neleidžiamas.',
                $exception->errors()['data.email'][0] ?? null,
            );
        }

        $this->assertGuest();
    }

    public function test_login_succeeds_from_an_allowed_address(): void
    {
        $user = User::factory()->create([
            'email' => 'office@appoi.test',
            'allowed_ips' => ['203.0.113.10'],
        ]);

        $component = Livewire::test(Login::class)
            ->fillForm([
                'email' => 'office@appoi.test',
                'password' => 'password',
            ]);

        request()->server->set('REMOTE_ADDR', '203.0.113.10');
        $component->instance()->authenticate();

        $this->assertAuthenticatedAs($user);
    }

    public function test_allowed_ips_are_saved_from_the_user_form(): void
    {
        $admin = User::factory()->create(['username' => 'ipadmin']);
        $user = User::factory()->create([
            'username' => 'ipuser',
            'email' => 'ipuser@appoi.test',
        ]);

        $this->actingAs($admin);

        Livewire::test(EditUser::class, ['record' => $user->getRouteKey()])
            ->fillForm(['allowed_ips' => "203.0.113.10\n198.51.100.8"])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame(['203.0.113.10', '198.51.100.8'], $user->refresh()->allowed_ips);

        Livewire::test(EditUser::class, ['record' => $user->getRouteKey()])
            ->fillForm(['allowed_ips' => 'ne-ip'])
            ->call('save')
            ->assertHasFormErrors(['allowed_ips']);

        $this->assertSame(['203.0.113.10', '198.51.100.8'], $user->refresh()->allowed_ips);
    }

    private function fromIp(string $ip): static
    {
        $this->withServerVariables(['REMOTE_ADDR' => $ip]);

        return $this;
    }
}
