<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Filament\Resources\Logs\LogResource;
use App\Filament\Resources\Logs\Pages\ListLogs;
use App\Models\Log;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class LogFilterTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_journal_can_be_filtered_by_action(): void
    {
        $admin = User::factory()->create(['roles' => [UserRole::Admin]]);
        $this->actingAs($admin);

        $login = Log::query()->create([
            'username' => $admin->email,
            'action' => Log::ACTION_LOGIN,
            'success' => true,
            'ip' => '127.0.0.1',
            'user_agent' => 'test',
        ]);
        $diagnoses = Log::query()->create([
            'username' => $admin->email,
            'action' => Log::ACTION_ESVEIKATA_DIAGNOSES_GET,
            'success' => true,
            'ip' => '127.0.0.1',
            'user_agent' => 'test',
        ]);

        Livewire::test(ListLogs::class)
            ->filterTable('action', Log::ACTION_LOGIN)
            ->assertCanSeeTableRecords([$login])
            ->assertCanNotSeeTableRecords([$diagnoses]);

        $this->assertSame('ESPBI skaitymas: atvykimas', LogResource::actionLabel(Log::ACTION_ESVEIKATA_ENCOUNTER_GET));
        $this->assertSame('ESPBI rašymas: atvykimas', LogResource::actionLabel(Log::ACTION_ESVEIKATA_ARRIVAL_CREATE));
        $this->assertSame('ESPBI skaitymas: dokumentas', LogResource::actionLabel(Log::ACTION_ESVEIKATA_DOCUMENT_GET));
        $this->assertSame('ESPBI rašymas: dokumentas', LogResource::actionLabel(Log::ACTION_ESVEIKATA_DOCUMENT_SEND));
        $this->assertSame('ESPBI rašymas: pasirašymas', LogResource::actionLabel(Log::ACTION_ESVEIKATA_DOCUMENT_SIGN));
        $this->assertSame('gray', LogResource::actionColor(Log::ACTION_ESVEIKATA_ENCOUNTER_GET));
        $this->assertSame('warning', LogResource::actionColor(Log::ACTION_ESVEIKATA_ARRIVAL_CREATE));
    }

    public function test_only_an_admin_can_delete_a_log_entry(): void
    {
        $admin = User::factory()->create(['roles' => [UserRole::Admin]]);
        $manager = User::factory()->create(['roles' => [UserRole::Manager]]);
        $doctor = User::factory()->create(['roles' => [UserRole::Doctor]]);
        $log = Log::query()->create([
            'user_id' => $doctor->id,
            'username' => $doctor->username,
            'action' => Log::ACTION_LOGIN,
            'success' => true,
            'ip' => '127.0.0.1',
            'user_agent' => 'test',
        ]);

        $this->actingAs($manager);
        Livewire::test(ListLogs::class)
            ->assertCanSeeTableRecords([$log])
            ->assertTableActionHidden('delete', $log);

        $this->assertTrue(Log::query()->whereKey($log->id)->exists());

        $this->actingAs($admin);
        Livewire::test(ListLogs::class)
            ->assertTableActionVisible('delete', $log)
            ->callTableAction('delete', $log);

        $this->assertFalse(Log::query()->whereKey($log->id)->exists());
    }
}
