<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Filament\Pages\CompanySettings;
use App\Models\CompanySetting;
use App\Models\User;
use App\Services\Mail\ApplyCompanyMail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class MailSettingsTest extends TestCase
{
    use RefreshDatabase;

    public function test_an_admin_can_save_resend_and_a_blank_key_keeps_the_stored_one(): void
    {
        $admin = User::factory()->create(['roles' => [UserRole::Admin]]);
        $this->actingAs($admin);

        Livewire::test(CompanySettings::class)
            ->fillForm([
                'mail_from_address' => 'noreply@appoi.lt',
                'mail_from_name' => 'Dantida',
                'resend_api_key' => 're_test_key',
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $setting = CompanySetting::query()->first();
        $this->assertSame('noreply@appoi.lt', $setting->mail_from_address);
        $this->assertSame('Dantida', $setting->mail_from_name);
        $this->assertSame('re_test_key', $setting->resend_api_key);

        Livewire::test(CompanySettings::class)
            ->assertSet('data.mail_from_address', 'noreply@appoi.lt')
            ->assertSet('data.resend_api_key', null)
            ->fillForm([
                'mail_from_name' => 'Dantida registratūra',
                'resend_api_key' => null,
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $setting->refresh();
        $this->assertSame('Dantida registratūra', $setting->mail_from_name);
        $this->assertSame('re_test_key', $setting->resend_api_key);
    }

    public function test_a_resend_key_switches_outgoing_mail_to_that_account(): void
    {
        CompanySetting::query()->create([
            'name' => 'UAB "Dantida"',
            'jar' => '144977842',
            'organization_id' => '1000101345',
            'environment' => 'production',
            'mail_from_address' => 'noreply@appoi.lt',
            'mail_from_name' => 'Dantida',
            'resend_api_key' => 're_test_key',
        ]);

        ApplyCompanyMail::apply();

        $this->assertSame('resend', config('mail.default'));
        $this->assertSame('re_test_key', config('services.resend.key'));
        $this->assertSame('noreply@appoi.lt', config('mail.from.address'));
        $this->assertSame('Dantida', config('mail.from.name'));
    }

    public function test_the_from_address_is_required_when_a_key_is_entered(): void
    {
        $admin = User::factory()->create(['roles' => [UserRole::Admin]]);
        $this->actingAs($admin);

        Livewire::test(CompanySettings::class)
            ->fillForm([
                'mail_from_address' => null,
                'resend_api_key' => 're_test_key',
            ])
            ->call('save')
            ->assertHasFormErrors(['mail_from_address']);
    }
}
