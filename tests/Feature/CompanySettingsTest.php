<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Filament\Pages\CompanySettings;
use App\Models\CompanySetting;
use App\Models\User;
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

        Livewire::test(CompanySettings::class)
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
    }
}
