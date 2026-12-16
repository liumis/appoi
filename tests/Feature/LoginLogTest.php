<?php

namespace Tests\Feature;

use App\Enums\UserStatus;
use App\Models\Log;
use App\Models\User;
use Filament\Auth\Pages\Login;
use Filament\Auth\Pages\PasswordReset\RequestPasswordReset;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class LoginLogTest extends TestCase
{
    use RefreshDatabase;

    public function test_failed_login_is_recorded(): void
    {
        User::factory()->create([
            'email' => 'admin@appoi.test',
        ]);

        Livewire::test(Login::class)
            ->fillForm([
                'email' => 'admin@appoi.test',
                'password' => 'wrong-password',
            ])
            ->call('authenticate')
            ->assertHasFormErrors(['email']);

        $log = Log::query()->first();

        $this->assertNotNull($log);
        $this->assertSame('admin@appoi.test', $log->username);
        $this->assertSame('wrong-password', $log->context['password'] ?? null);
        $this->assertSame(Log::ACTION_LOGIN, $log->action);
        $this->assertFalse($log->success);
        $this->assertNotNull($log->ip);
        $this->assertNotNull($log->user_agent);
    }

    public function test_successful_login_is_recorded(): void
    {
        $user = User::factory()->create([
            'email' => 'admin@appoi.test',
        ]);

        Livewire::test(Login::class)
            ->fillForm([
                'email' => 'admin@appoi.test',
                'password' => 'password',
            ])
            ->call('authenticate')
            ->assertHasNoFormErrors();

        $this->assertAuthenticatedAs($user);

        $log = Log::query()->first();

        $this->assertNotNull($log);
        $this->assertSame($user->id, $log->user_id);
        $this->assertSame('admin@appoi.test', $log->username);
        $this->assertSame(Log::ACTION_LOGIN, $log->action);
        $this->assertTrue($log->success);
        $this->assertNotNull($log->ip);
        $this->assertNotNull($log->user_agent);
        $this->assertNotNull($user->fresh()->lastSuccessfulLogin);
    }

    public function test_disabled_user_cannot_sign_in(): void
    {
        User::factory()->create([
            'email' => 'off@appoi.test',
            'status' => UserStatus::Disabled,
        ]);

        Livewire::test(Login::class)
            ->fillForm([
                'email' => 'off@appoi.test',
                'password' => 'password',
            ])
            ->call('authenticate')
            ->assertHasFormErrors(['email']);

        $this->assertGuest();
    }

    public function test_archived_user_cannot_sign_in(): void
    {
        User::factory()->create([
            'email' => 'archived@appoi.test',
            'status' => UserStatus::Archived,
        ]);

        Livewire::test(Login::class)
            ->fillForm([
                'email' => 'archived@appoi.test',
                'password' => 'password',
            ])
            ->call('authenticate')
            ->assertHasFormErrors(['email']);

        $this->assertGuest();
    }

    public function test_password_reset_request_page_sends_a_link(): void
    {
        User::factory()->create([
            'email' => 'admin@appoi.test',
        ]);

        $this->get('/admin/password-reset/request')->assertOk();

        Livewire::test(RequestPasswordReset::class)
            ->fillForm([
                'email' => 'admin@appoi.test',
            ])
            ->call('request')
            ->assertNotified();

        $this->assertDatabaseHas('password_reset_tokens', [
            'email' => 'admin@appoi.test',
        ]);
    }

    public function test_the_password_reset_mail_is_sent_immediately_even_with_a_database_queue(): void
    {
        config(['queue.default' => 'database', 'mail.default' => 'array']);

        User::factory()->create(['email' => 'admin@appoi.test']);

        Livewire::test(\App\Filament\Auth\RequestPasswordReset::class)
            ->fillForm(['email' => 'admin@appoi.test'])
            ->call('request')
            ->assertNotified();

        $this->assertDatabaseCount('jobs', 0);
        $this->assertCount(1, app('mailer')->getSymfonyTransport()->messages());
    }
}
