<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Filament\Resources\Logs\LogResource;
use App\Models\Log;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Support\Impersonation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ImpersonationTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_logs_in_as_another_user_and_returns_with_both_steps_logged(): void
    {
        $admin = User::factory()->create(['username' => 'boss', 'roles' => [UserRole::Admin]]);
        $registrator = User::factory()->create(['username' => 'registratura', 'roles' => [UserRole::Registrator]]);

        $this->actingAs($admin)->get('/admin/calendar')->assertOk()->assertSee('Prisijungti kaip…');

        $this->assertTrue(Impersonation::start($registrator));
        $this->assertAuthenticatedAs($registrator);

        $this->get('/admin/calendar')
            ->assertOk()
            ->assertSee('Prisijungta kaip')
            ->assertSee('Grįžti į boss')
            ->assertDontSee('Prisijungti kaip…');

        $this->get('/admin/users')->assertForbidden();

        $start = Log::query()->where('action', Log::ACTION_IMPERSONATE_START)->sole();
        $this->assertSame('registratura', $start->username);
        $this->assertSame($registrator->id, $start->user_id);
        $this->assertSame('boss', $start->context['impersonator']);

        $this->post(route('impersonation.stop'))->assertRedirect();
        $this->assertAuthenticatedAs($admin);
        $this->assertFalse(Impersonation::active());

        $stop = Log::query()->where('action', Log::ACTION_IMPERSONATE_STOP)->sole();
        $this->assertSame('registratura', $stop->username);
        $this->assertSame('boss', $stop->context['impersonator']);
        $this->assertSame(0, Log::query()->where('action', Log::ACTION_LOGIN)->count());

        $this->get('/admin/users')->assertOk();
    }

    public function test_only_admins_can_impersonate_and_only_active_non_admin_users(): void
    {
        $admin = User::factory()->create(['roles' => [UserRole::Admin]]);
        $otherAdmin = User::factory()->create(['roles' => [UserRole::Admin]]);
        $archived = User::factory()->create(['roles' => [UserRole::Doctor], 'status' => UserStatus::Archived]);
        $manager = User::factory()->create(['roles' => [UserRole::Manager]]);
        $doctor = User::factory()->create(['roles' => [UserRole::Doctor]]);

        $this->actingAs($manager);
        $this->assertFalse(Impersonation::start($doctor));
        $this->assertAuthenticatedAs($manager);

        $this->actingAs($admin);
        $this->assertFalse(Impersonation::start($otherAdmin));
        $this->assertFalse(Impersonation::start($archived));
        $this->assertFalse(Impersonation::start($admin));
        $this->assertAuthenticatedAs($admin);

        $options = Impersonation::targetOptions();
        $this->assertArrayHasKey($manager->id, $options);
        $this->assertArrayHasKey($doctor->id, $options);
        $this->assertArrayNotHasKey($otherAdmin->id, $options);
        $this->assertArrayNotHasKey($archived->id, $options);
        $this->assertArrayNotHasKey($admin->id, $options);

        $this->assertSame(0, Log::query()->count());
    }

    public function test_actions_during_impersonation_name_the_administrator_and_ip_limits_of_the_user_do_not_apply(): void
    {
        $admin = User::factory()->create(['username' => 'boss', 'roles' => [UserRole::Admin]]);
        $doctor = User::factory()->create(['roles' => [UserRole::Doctor], 'allowed_ips' => ['203.0.113.10']]);

        $this->actingAs($admin);
        Impersonation::start($doctor);

        $this->get('/admin/calendar')->assertOk();
        $this->assertAuthenticatedAs($doctor);

        ActivityLogger::record(Log::ACTION_LOGIN_2FA, true, $doctor->username, $doctor->id);

        $this->assertSame('boss', Log::query()->where('action', Log::ACTION_LOGIN_2FA)->sole()->context['impersonator']);
    }

    public function test_only_admins_see_impersonation_in_the_journal(): void
    {
        $admin = User::factory()->create(['username' => 'boss', 'roles' => [UserRole::Admin]]);
        $manager = User::factory()->create(['roles' => [UserRole::Manager]]);
        $doctor = User::factory()->create(['roles' => [UserRole::Doctor]]);

        $this->actingAs($admin);
        Impersonation::start($doctor);
        ActivityLogger::record(Log::ACTION_LOGIN_2FA, true, $doctor->username, $doctor->id);
        Impersonation::stop();

        ActivityLogger::record(Log::ACTION_LOGIN, true, $doctor->username, $doctor->id);

        $this->assertSame(
            [Log::ACTION_IMPERSONATE_START, Log::ACTION_LOGIN_2FA, Log::ACTION_IMPERSONATE_STOP, Log::ACTION_LOGIN],
            LogResource::getEloquentQuery()->orderBy('id')->pluck('action')->all(),
        );

        $this->actingAs($manager);

        $this->assertSame([Log::ACTION_LOGIN], LogResource::getEloquentQuery()->pluck('action')->all());
    }
}
