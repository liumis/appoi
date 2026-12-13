<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Filament\Pages\DataImport;
use App\Models\CompanySetting;
use App\Models\Customer;
use App\Models\User;
use App\Services\DataTransfer\DataDump;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

class DataImportTest extends TestCase
{
    use RefreshDatabase;

    private string $path;

    protected function setUp(): void
    {
        parent::setUp();

        $this->path = tempnam(sys_get_temp_dir(), 'dump').'.ndjson.gz';
    }

    protected function tearDown(): void
    {
        @unlink($this->path);

        parent::tearDown();
    }

    public function test_only_admins_see_the_import_page(): void
    {
        $this->actingAs(User::factory()->create(['roles' => [UserRole::Manager]]));
        $this->assertFalse(DataImport::canAccess());

        $this->actingAs(User::factory()->create(['roles' => [UserRole::Admin]]));
        $this->assertTrue(DataImport::canAccess());
    }

    public function test_a_dump_is_uploaded_imported_in_steps_and_cannot_be_imported_twice(): void
    {
        $admin = User::factory()->create(['roles' => [UserRole::Admin]]);
        Customer::query()->create(['name' => 'Asta', 'surname' => 'Testiene']);
        Customer::query()->create(['name' => 'Jonas', 'surname' => 'Jonaitis']);
        DB::table('customers')->where('name', 'Asta')->update(['birthdate' => '']);

        CompanySetting::query()->create([
            'name' => 'UAB "Dantida"',
            'jar' => '144977842',
            'organization_id' => '1000101345',
            'environment' => 'production',
            'sms_gateway_key' => 'secret-sms-key',
        ]);

        app(DataDump::class)->export($this->path);

        // Tikslinė aplinka turi kitokius duomenis, kuriuos importas pakeičia.
        DB::table('customers')->delete();
        Customer::query()->create(['name' => 'Likęs', 'surname' => 'Senas']);
        DB::table('company_settings')->delete();

        $this->actingAs($admin);

        $page = Livewire::test(DataImport::class)
            ->set('dump', UploadedFile::fake()->createWithContent('dump.ndjson.gz', file_get_contents($this->path)))
            ->call('start')
            ->assertSet('running', true)
            ->assertSet('error', '');

        for ($i = 0; $i < 20 && $page->get('running'); $i++) {
            $page->call('step');
        }

        $page->assertSet('running', false)
            ->assertSet('finished', true)
            ->assertSet('error', '');

        $this->assertSame(['Asta', 'Jonas'], DB::table('customers')->orderBy('id')->pluck('name')->all());
        $this->assertNull(DB::table('customers')->where('name', 'Asta')->value('birthdate'));
        $this->assertSame(1, DB::table('users')->count());
        $this->assertNull(CompanySetting::query()->first()->sms_gateway_key);

        Livewire::test(DataImport::class)
            ->assertSet('finished', true)
            ->assertSee('Duomenys jau perkelti');
    }

    public function test_a_wrong_file_is_rejected_and_nothing_is_changed(): void
    {
        $this->actingAs(User::factory()->create(['roles' => [UserRole::Admin]]));
        Customer::query()->create(['name' => 'Asta', 'surname' => 'Testiene']);

        file_put_contents($this->path, gzencode("nesąmonė\n"));

        Livewire::test(DataImport::class)
            ->set('dump', UploadedFile::fake()->createWithContent('dump.ndjson.gz', file_get_contents($this->path)))
            ->call('start')
            ->assertSet('running', false)
            ->assertSet('error', 'Tai nėra tinkamas duomenų failas.');

        $this->assertSame(1, DB::table('customers')->count());
    }
}
