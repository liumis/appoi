<?php

namespace Tests\Feature;

use App\Filament\Auth\Login;
use App\Filament\Resources\Logs\LogResource;
use App\Models\Log;
use App\Models\User;
use App\Notifications\VerifyEmailAuthentication;
use Filament\Auth\MultiFactor\Email\EmailAuthentication;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Tests\TestCase;

class EmailAuthenticationTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_without_two_factor_signs_in_without_a_code(): void
    {
        $user = User::factory()->create([
            'email' => 'plain@appoi.test',
            'has_email_authentication' => false,
        ]);

        Livewire::test(Login::class)
            ->fillForm([
                'email' => 'plain@appoi.test',
                'password' => 'password',
            ])
            ->call('authenticate')
            ->assertHasNoFormErrors();

        $this->assertAuthenticatedAs($user);
        $this->assertNotNull(session('auth.login_at'));
    }

    public function test_enabled_two_factor_requires_the_emailed_code(): void
    {
        Notification::fake();

        $user = User::factory()->create([
            'email' => 'twofa@appoi.test',
            'has_email_authentication' => true,
        ]);

        $this->fixedCode();

        $component = Livewire::test(Login::class)
            ->fillForm([
                'email' => 'twofa@appoi.test',
                'password' => 'password',
            ])
            ->call('authenticate')
            ->assertHasNoFormErrors();

        $this->assertGuest();
        $this->assertNotNull($component->get('userUndertakingMultiFactorAuthentication'));

        Notification::assertSentTo($user, VerifyEmailAuthentication::class, function (VerifyEmailAuthentication $notification): bool {
            return $notification->code === '123456' && $notification->codeExpiryMinutes === 60;
        });

        $component
            ->fillForm(['email_code.code' => '000000'], 'multiFactorChallengeForm')
            ->call('authenticate')
            ->assertHasFormErrors(['email_code.code'], 'multiFactorChallengeForm');

        $this->assertGuest();

        $failed = Log::query()->where('action', Log::ACTION_LOGIN_2FA)->where('success', false)->first();
        $this->assertNotNull($failed);
        $this->assertSame($user->id, $failed->user_id);
        $this->assertSame('twofa@appoi.test', $failed->username);
        $this->assertNotNull($failed->ip);
        $this->assertSame('2FA', LogResource::actionLabel(Log::ACTION_LOGIN_2FA));

        $component
            ->fillForm(['email_code.code' => '123456'], 'multiFactorChallengeForm')
            ->call('authenticate')
            ->assertHasNoFormErrors();

        $this->assertAuthenticatedAs($user);

        $accepted = Log::query()->where('action', Log::ACTION_LOGIN_2FA)->where('success', true)->first();
        $this->assertNotNull($accepted);
        $this->assertSame($user->id, $accepted->user_id);
    }

    public function test_code_expires_after_one_hour(): void
    {
        Notification::fake();

        User::factory()->create([
            'email' => 'expired@appoi.test',
            'has_email_authentication' => true,
        ]);

        $this->fixedCode();

        $component = Livewire::test(Login::class)
            ->fillForm([
                'email' => 'expired@appoi.test',
                'password' => 'password',
            ])
            ->call('authenticate');

        $this->travel(61)->minutes();

        $component
            ->fillForm(['email_code.code' => '123456'], 'multiFactorChallengeForm')
            ->call('authenticate')
            ->assertHasFormErrors(['email_code.code'], 'multiFactorChallengeForm');

        $this->assertGuest();
    }

    public function test_session_older_than_one_day_requires_login(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->withSession(['auth.login_at' => now()->subHours(25)->toIso8601String()])
            ->get('/admin')
            ->assertRedirect(Filament::getLoginUrl());

        $this->assertGuest();
    }

    public function test_current_session_without_a_login_stamp_stays_signed_in(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get('/admin')
            ->assertSessionHas('auth.login_at');

        $this->assertAuthenticatedAs($user);
    }

    public function test_the_two_factor_mail_shows_the_code_in_the_branded_template(): void
    {
        $user = User::factory()->create();
        $mail = (new VerifyEmailAuthentication('123456', 60))->toMail($user);
        $html = (string) $mail->render();

        $this->assertSame('Prisijungimo kodas', $mail->subject);
        $this->assertStringContainsString('123456', $html);
        $this->assertStringContainsString('Įveskite šį kodą', $html);
        $this->assertStringContainsString('1 valandą', $html);
        $this->assertStringContainsString('data:image/png;base64,', $html);
        $this->assertStringContainsString('Prisijungti', $html);
        $this->assertStringContainsString('/admin/login', $html);
    }

    private function fixedCode(): void
    {
        $provider = Filament::getPanel('admin')->getMultiFactorAuthenticationProviders()['email_code'] ?? null;

        $this->assertInstanceOf(EmailAuthentication::class, $provider);

        $provider->generateCodesUsing(fn (): string => '123456');
    }
}
