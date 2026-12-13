<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class PushDataToCloudTest extends TestCase
{
    use RefreshDatabase;

    private string $file;

    protected function setUp(): void
    {
        parent::setUp();

        $this->file = tempnam(sys_get_temp_dir(), 'cloud').'.sqlite';
        touch($this->file);

        config(['database.connections.cloud' => [
            'driver' => 'sqlite',
            'database' => $this->file,
            'prefix' => '',
            'foreign_key_constraints' => true,
        ]]);

        Artisan::call('migrate', ['--database' => 'cloud', '--force' => true]);
    }

    protected function tearDown(): void
    {
        DB::purge('cloud');
        @unlink($this->file);

        parent::tearDown();
    }

    public function test_it_copies_everything_replaces_the_seeded_user_and_cleans_empty_dates(): void
    {
        $user = User::factory()->create(['username' => 'jonas']);
        Customer::query()->create(['name' => 'Asta', 'surname' => 'Testiene']);
        DB::table('customers')->update(['birthdate' => '']);

        DB::connection('cloud')->table('users')->insert([
            'name' => 'Senas',
            'username' => 'senas',
            'email' => 'senas@example.com',
            'password' => 'x',
        ]);

        $this->artisan('data:push-to-cloud')
            ->expectsOutputToContain('eilučių skaičiai sutampa')
            ->assertSuccessful();

        $this->assertSame([$user->id], DB::connection('cloud')->table('users')->pluck('id')->all());
        $this->assertSame('jonas', DB::connection('cloud')->table('users')->value('username'));
        $this->assertSame(1, DB::connection('cloud')->table('customers')->count());
        $this->assertNull(DB::connection('cloud')->table('customers')->value('birthdate'));
    }

    public function test_it_refuses_to_run_twice(): void
    {
        Customer::query()->create(['name' => 'Asta', 'surname' => 'Testiene']);

        $this->artisan('data:push-to-cloud')->assertSuccessful();

        Customer::query()->create(['name' => 'Naujas', 'surname' => 'Pacientas']);

        $this->artisan('data:push-to-cloud')
            ->expectsOutputToContain('Importas vykdomas tik vieną kartą')
            ->assertFailed();

        $this->assertSame(1, DB::connection('cloud')->table('customers')->count());
    }
}
