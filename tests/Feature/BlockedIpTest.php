<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Filament\Auth\Login;
use App\Filament\Auth\RequestPasswordReset;
use App\Filament\Resources\BlockedIps\Pages\CreateBlockedIp;
use App\Models\BlockedIp;
use App\Models\Log;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

class BlockedIpTest extends TestCase
{
    use RefreshDatabase;

    private string $ip = '127.0.0.1';

    protected function setUp(): void
    {
        parent::setUp();

        $this->app->rebinding('request', function ($app, $request): void {
            $request->server->set('REMOTE_ADDR', $this->ip);
        });
    }

    public function test_the_fifth_wrong_password_blocks_the_ip_and_ends_every_session(): void
    {
        $user = User::factory()->create(['email' => 'victim@appoi.test']);
        $this->fromIp('203.0.113.50');

        foreach (range(1, 4) as $attempt) {
            try {
                $this->failLogin('victim@appoi.test', 'wrong-pass');
                $this->fail('Neteisingas slaptažodis turėjo būti atmestas.');
            } catch (ValidationException $exception) {
                $this->assertNotSame('Šis IP adresas užblokuotas.', $exception->errors()['data.email'][0] ?? null);
            }

            $this->assertSame(0, BlockedIp::query()->count(), 'Bandymas '.$attempt.' dar neturi blokuoti.');
        }

        try {
            $this->failLogin('victim@appoi.test', 'wrong-pass');
            $this->fail('Penktas bandymas turėjo užblokuoti IP.');
        } catch (ValidationException $exception) {
            $this->assertSame('Šis IP adresas užblokuotas.', $exception->errors()['data.email'][0] ?? null);
        }

        $this->assertSame('203.0.113.50', BlockedIp::query()->value('ip'));
        $this->assertSame(1, $user->refresh()->session_version);
        $this->assertTrue(Log::query()->where('action', Log::ACTION_IP_BLOCKED)->exists());

        $this->fromIp('198.51.100.8')
            ->actingAs($user)
            ->withSession([
                'auth.login_at' => now()->toIso8601String(),
                'auth.session_version' => 0,
            ])
            ->get('/admin')
            ->assertRedirect(Filament::getLoginUrl());

        $this->assertGuest();

        $this->fromIp('203.0.113.50')
            ->get('/admin/login')
            ->assertForbidden()
            ->assertSee('Šis IP adresas užblokuotas.');
    }

    public function test_a_successful_login_clears_the_guesses(): void
    {
        $user = User::factory()->create([
            'email' => 'office@appoi.test',
        ]);
        $this->fromIp('203.0.113.60');

        foreach (range(1, 4) as $ignored) {
            try {
                $this->failLogin('office@appoi.test', 'wrong-pass');
            } catch (ValidationException) {
            }
        }

        $component = Livewire::test(Login::class)
            ->fillForm([
                'email' => 'office@appoi.test',
                'password' => 'password',
            ]);

        request()->server->set('REMOTE_ADDR', $this->ip);
        $component->instance()->authenticate();

        $this->assertAuthenticatedAs($user);
        auth()->logout();

        $this->travel(61)->seconds();

        foreach (range(1, 4) as $ignored) {
            try {
                $this->failLogin('office@appoi.test', 'wrong-pass');
            } catch (ValidationException) {
            }
        }

        $this->assertSame(0, BlockedIp::query()->count());
    }

    public function test_a_correct_password_from_a_forbidden_address_is_not_a_guess(): void
    {
        User::factory()->create([
            'email' => 'fixed@appoi.test',
            'allowed_ips' => ['203.0.113.10'],
        ]);
        $this->fromIp('198.51.100.20');

        foreach (range(1, 5) as $ignored) {
            try {
                $this->failLogin('fixed@appoi.test', 'password');
            } catch (ValidationException $exception) {
                $this->assertSame(
                    'Prisijungimas iš šio IP adreso neleidžiamas.',
                    $exception->errors()['data.email'][0] ?? null,
                );
            }
        }

        $this->assertSame(0, BlockedIp::query()->count());
    }

    public function test_password_reset_is_allowed_once_every_five_minutes_per_email(): void
    {
        $limited = 'Šiam el. paštui priminimą galima siųsti kartą per 5 min.';
        $user = User::factory()->create(['email' => 'reset@appoi.test']);
        $other = User::factory()->create(['email' => 'kitas@appoi.test']);

        Livewire::test(RequestPasswordReset::class)
            ->fillForm(['email' => $user->email])
            ->call('request')
            ->assertNotNotified($limited);

        Livewire::test(RequestPasswordReset::class)
            ->fillForm(['email' => 'RESET@appoi.test'])
            ->call('request')
            ->assertNotified($limited);

        Livewire::test(RequestPasswordReset::class)
            ->fillForm(['email' => $other->email])
            ->call('request')
            ->assertNotNotified($limited);

        $this->travel(5)->minutes();

        Livewire::test(RequestPasswordReset::class)
            ->fillForm(['email' => $user->email])
            ->call('request')
            ->assertNotNotified($limited);
    }

    public function test_clinic_staff_can_block_an_address_and_a_doctor_cannot_open_the_list(): void
    {
        $registrator = User::factory()->create(['roles' => [UserRole::Registrator]]);
        $doctor = User::factory()->create(['roles' => [UserRole::Doctor]]);

        $this->actingAs($doctor)->get('/admin/blocked-ips')->assertForbidden();

        $this->fromIp('203.0.113.10')->actingAs($registrator);

        $this->livewire(CreateBlockedIp::class)
            ->fillForm(['ip' => '203.0.113.10', 'reason' => 'Sava'])
            ->call('create')
            ->assertHasFormErrors(['ip']);

        $this->livewire(CreateBlockedIp::class)
            ->fillForm(['ip' => '198.51.100.77', 'reason' => 'Svečias'])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertSame('198.51.100.77', BlockedIp::query()->value('ip'));
        $this->assertSame($registrator->id, BlockedIp::query()->value('user_id'));

        $this->fromIp('198.51.100.77')
            ->get('/admin/login')
            ->assertForbidden();
    }

    private function failLogin(string $email, string $password): void
    {
        $component = Livewire::test(Login::class)
            ->fillForm([
                'email' => $email,
                'password' => $password,
            ]);

        request()->server->set('REMOTE_ADDR', $this->ip);
        $component->instance()->authenticate();
    }

    private function livewire(string $component): Testable
    {
        $testable = Livewire::test($component);
        $broker = (new \ReflectionProperty($testable, 'requestBroker'))->getValue($testable);
        $broker->withServerVariables(['REMOTE_ADDR' => $this->ip]);

        return $testable;
    }

    private function fromIp(string $ip): static
    {
        $this->ip = $ip;
        $this->withServerVariables(['REMOTE_ADDR' => $ip]);
        request()->server->set('REMOTE_ADDR', $ip);

        return $this;
    }
}
