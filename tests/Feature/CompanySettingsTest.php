<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Filament\Pages\CompanySettings;
use App\Models\CompanySetting;
use App\Models\User;
use App\Services\Espbi\EsveikataDoctors;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class CompanySettingsTest extends TestCase
{
    use RefreshDatabase;

    public function test_company_data_for_esveikata_can_be_saved(): void
    {
        $admin = User::factory()->create(['roles' => [UserRole::Admin]]);

        $this->actingAs($admin);

        Livewire::test(CompanySettings::class)
            ->assertSet('data.name', 'UAB "Dantida"')
            ->assertSet('data.jar', '144977842')
            ->assertSet('data.organization_id', '1000101345')
            ->assertSet('data.ipr_reception_id', '33592')
            ->assertSet('data.specialty_codes', '2261')
            ->assertSet('data.environment', 'production')
            ->fillForm([
                'private_key' => "-----BEGIN PRIVATE KEY-----\nabc\n-----END PRIVATE KEY-----",
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $setting = CompanySetting::query()->first();

        $this->assertNotNull($setting);
        $this->assertSame('UAB "Dantida"', $setting->name);
        $this->assertSame('144977842', $setting->jar);
        $this->assertSame('1000101345', $setting->organization_id);
        $this->assertSame('2261', $setting->specialty_codes);
        $this->assertStringContainsString('BEGIN PRIVATE KEY', $setting->private_key);
        $this->assertNotNull($setting->private_key_saved_at);

        $savedAt = $setting->private_key_saved_at->timezone(config('app.timezone'))->format('Y-m-d H:i');

        Livewire::test(CompanySettings::class)
            ->assertSee('Raktas įkeltas '.$savedAt)
            ->fillForm([
                'name' => 'UAB "Dantida"',
                'organization_id' => '1000141149',
                'environment' => 'training',
                'private_key' => null,
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $setting->refresh();

        $this->assertSame('1000141149', $setting->organization_id);
        $this->assertSame('training', $setting->environment);
        $this->assertStringContainsString('BEGIN PRIVATE KEY', $setting->private_key);
        $this->assertSame($savedAt, $setting->private_key_saved_at->timezone(config('app.timezone'))->format('Y-m-d H:i'));
    }

    public function test_settings_say_when_the_private_key_is_missing(): void
    {
        $this->actingAs(User::factory()->create(['roles' => [UserRole::Admin]]));

        Livewire::test(CompanySettings::class)
            ->assertSee('Rakto dar nėra.');
    }

    public function test_calendar_slot_defaults_to_fifteen_minutes_and_can_be_changed(): void
    {
        $this->actingAs(User::factory()->create(['roles' => [UserRole::Admin]]));

        $this->assertSame(15, CompanySetting::calendarSlotMinutes());
        $this->get('/admin/calendar')->assertOk()->assertSee('data-slot-minutes="15"', false);

        Livewire::test(CompanySettings::class)
            ->assertSet('data.calendar_slot_minutes', 15)
            ->fillForm(['calendar_slot_minutes' => '20'])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame(20, CompanySetting::calendarSlotMinutes());
        $this->get('/admin/calendar')->assertOk()->assertSee('data-slot-minutes="20"', false);

        Livewire::test(CompanySettings::class)
            ->fillForm(['calendar_slot_minutes' => '7'])
            ->call('save')
            ->assertHasFormErrors(['calendar_slot_minutes']);
    }

    public function test_admin_can_open_the_esveikata_doctors_list(): void
    {
        $this->actingAs(User::factory()->create(['roles' => [UserRole::Admin]]));

        $doctors = $this->createMock(EsveikataDoctors::class);
        $doctors->method('list')->willReturn([
            [
                'id' => '8673096758',
                'name' => 'Karolis Gairionis',
                'qualificationCode' => '226101',
                'qualificationName' => 'Gydytojas odontologas',
                'local' => 'Karolis Gairionis',
            ],
        ]);
        $this->app->instance(EsveikataDoctors::class, $doctors);

        Livewire::test(CompanySettings::class)
            ->assertSee('Gauti gydytojus iš e.sveikatos')
            ->assertSee('Gydytojai imami iš išsaugotos aplinkos')
            ->assertActionVisible('fetchEsveikataDoctors')
            ->mountAction('fetchEsveikataDoctors')
            ->assertActionMounted('fetchEsveikataDoctors')
            ->assertMountedActionModalSee('Karolis Gairionis')
            ->assertMountedActionModalSee('8673096758')
            ->assertMountedActionModalSee('Gydytojas odontologas')
            ->assertMountedActionModalDontSee('Tikri klinikos numeriai yra Gamyboje.');
    }

    public function test_pub_doctors_list_says_the_numbers_are_not_production(): void
    {
        $this->actingAs(User::factory()->create(['roles' => [UserRole::Admin]]));
        CompanySetting::query()->create([
            'name' => 'UAB "Dantida"',
            'jar' => '144977842',
            'organization_id' => '1000101345',
            'environment' => 'pub',
            'espbi_enabled' => true,
        ]);

        $doctors = $this->createMock(EsveikataDoctors::class);
        $doctors->method('list')->willReturn([]);
        $this->app->instance(EsveikataDoctors::class, $doctors);

        Livewire::test(CompanySettings::class)
            ->mountAction('fetchEsveikataDoctors')
            ->assertSee('padalinys 1000141149')
            ->assertMountedActionModalSee('Aplinka: PUB')
            ->assertMountedActionModalSee('Tikri klinikos numeriai yra Gamyboje.');
    }

    public function test_esveikata_doctors_button_hides_when_espbi_is_off(): void
    {
        $this->actingAs(User::factory()->create(['roles' => [UserRole::Admin]]));
        CompanySetting::query()->create([
            'name' => 'UAB "Dantida"',
            'jar' => '144977842',
            'organization_id' => '1000101345',
            'environment' => 'production',
            'espbi_enabled' => false,
        ]);

        Livewire::test(CompanySettings::class)
            ->assertActionHidden('fetchEsveikataDoctors');
    }
}
