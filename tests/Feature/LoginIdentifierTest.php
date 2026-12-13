<?php

namespace Tests\Feature;

use App\Enums\UserStatus;
use App\Filament\Auth\Login;
use App\Models\Log;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class LoginIdentifierTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_login_field_accepts_a_username_email_or_phone(): void
    {
        $user = User::factory()->create([
            'username' => 'agne',
            'email' => 'agne@appoi.test',
            'phone' => '+37061234567',
        ]);

        $this->get('/admin/login')
            ->assertSee('Login, el paštas arba telefonas')
            ->assertDontSee('Prisijunkite prie savo paskyros');

        Livewire::test(Login::class)
            ->fillForm([
                'email' => 'Agne',
                'password' => 'password',
            ])
            ->call('authenticate')
            ->assertHasNoFormErrors();

        $this->assertAuthenticatedAs($user);

        auth()->logout();

        Livewire::test(Login::class)
            ->fillForm([
                'email' => 'AGNE@appoi.test',
                'password' => 'password',
            ])
            ->call('authenticate')
            ->assertHasNoFormErrors();

        auth()->logout();

        Livewire::test(Login::class)
            ->fillForm([
                'email' => '8 612 34567',
                'password' => 'password',
            ])
            ->call('authenticate')
            ->assertHasNoFormErrors();

        $this->assertAuthenticatedAs($user);
    }

    public function test_a_shared_phone_does_not_sign_in(): void
    {
        User::factory()->create([
            'username' => 'pirmas',
            'email' => 'pirmas@appoi.test',
            'phone' => '+37060000001',
        ]);
        User::factory()->create([
            'username' => 'antras',
            'email' => 'antras@appoi.test',
            'phone' => '860000001',
        ]);

        Livewire::test(Login::class)
            ->fillForm([
                'email' => '+37060000001',
                'password' => 'password',
            ])
            ->call('authenticate')
            ->assertHasFormErrors(['email']);

        $this->assertGuest();

        $log = Log::query()->first();

        $this->assertNotNull($log);
        $this->assertSame('+37060000001', $log->username);
        $this->assertFalse($log->success);
    }

    public function test_a_disabled_user_cannot_sign_in_with_a_username(): void
    {
        User::factory()->create([
            'username' => 'isjungtas',
            'status' => UserStatus::Disabled,
        ]);

        Livewire::test(Login::class)
            ->fillForm([
                'email' => 'isjungtas',
                'password' => 'password',
            ])
            ->call('authenticate')
            ->assertHasFormErrors(['email']);

        $this->assertGuest();
    }
}
