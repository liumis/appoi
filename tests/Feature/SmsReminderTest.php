<?php

namespace Tests\Feature;

use App\Enums\CustomerInformed;
use App\Enums\UserRole;
use App\Filament\Pages\CompanySettings;
use App\Models\CompanySetting;
use App\Models\Customer;
use App\Models\SmsDevice;
use App\Models\SmsMessage;
use App\Models\SmsTemplate;
use App\Models\User;
use App\Models\Visit;
use App\Models\VisitType;
use App\Services\Sms\SmsGateway;
use App\Services\Sms\SmsReminders;
use App\Services\Sms\SmsReplies;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\TestCase;

class SmsReminderTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_templates_are_available_to_admins_only(): void
    {
        $admin = User::factory()->create(['roles' => [UserRole::Admin]]);
        $doctor = User::factory()->create(['roles' => [UserRole::Doctor]]);

        $this->actingAs($admin)
            ->get('/admin/sms-templates')
            ->assertOk()
            ->assertSee('Priminimas')
            ->assertSee('<%g%>');

        $this->actingAs($doctor)
            ->get('/admin/sms-templates')
            ->assertForbidden();
    }

    public function test_only_one_template_is_used_for_reminders(): void
    {
        $first = SmsTemplate::query()->where('is_reminder', true)->firstOrFail();

        SmsTemplate::query()->create([
            'name' => 'Kitas',
            'body' => 'Kitas <%p%>',
            'is_reminder' => true,
        ]);

        $this->assertFalse($first->refresh()->is_reminder);
        $this->assertSame(1, SmsTemplate::query()->where('is_reminder', true)->count());
    }

    public function test_a_device_target_includes_the_sim_slot(): void
    {
        $device = SmsDevice::query()->create([
            'name' => 'Registratūra',
            'device_id' => '9',
            'sim' => 2,
            'is_default' => true,
        ]);

        $this->assertSame('9|1', $device->target());
    }

    public function test_reminders_are_not_sent_while_the_gateway_is_off(): void
    {
        Http::preventStrayRequests();
        config(['sms.key' => 'test-key']);
        $this->setSmsEnabled(false);

        $result = app(SmsReminders::class)->send();

        $this->assertFalse($result['enabled']);
        Http::assertNothingSent();
    }

    public function test_the_gateway_is_off_until_an_administrator_turns_it_on(): void
    {
        config(['sms.key' => 'test-key']);

        $this->assertFalse(app(SmsGateway::class)->enabled());

        $this->setSmsEnabled(true);

        $this->assertTrue(app(SmsGateway::class)->enabled());

        config(['sms.key' => null]);

        $this->assertFalse(app(SmsGateway::class)->enabled());
    }

    public function test_the_settings_page_turns_sms_on_and_off(): void
    {
        $admin = User::factory()->create(['roles' => [UserRole::Admin]]);

        $this->actingAs($admin);

        Livewire::test(CompanySettings::class)
            ->assertSet('data.sms_enabled', false)
            ->fillForm(['sms_enabled' => true])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertTrue(CompanySetting::smsEnabled());

        Livewire::test(CompanySettings::class)
            ->assertSet('data.sms_enabled', true)
            ->fillForm(['sms_enabled' => false])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertFalse(CompanySetting::smsEnabled());
    }

    public function test_the_gateway_key_is_saved_in_settings_encrypted_and_wins_over_env(): void
    {
        config(['sms.key' => 'env-key']);
        $admin = User::factory()->create(['roles' => [UserRole::Admin]]);
        $this->actingAs($admin);

        $this->assertSame('env-key', CompanySetting::smsGatewayKey());

        Livewire::test(CompanySettings::class)
            ->fillForm([
                'name' => 'UAB "Dantida"',
                'jar' => '144977842',
                'organization_id' => '1000101345',
                'specialty_codes' => '2261',
                'environment' => 'production',
                'sms_gateway_key' => ' saved-key ',
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame('saved-key', CompanySetting::smsGatewayKey());
        $this->assertNotSame('saved-key', DB::table('company_settings')->value('sms_gateway_key'));
        $this->assertArrayNotHasKey('sms_gateway_key', CompanySetting::query()->first()->toArray());

        Livewire::test(CompanySettings::class)
            ->assertSet('data.sms_gateway_key', null)
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame('saved-key', CompanySetting::smsGatewayKey());
    }

    public function test_tomorrow_visit_receives_the_reminder_template(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-11-18 10:00:00', 'Europe/Vilnius'));
        $this->enableGateway();
        [$admin, $doctor, $cabinet] = $this->staff();
        $type = $this->type();
        $device = SmsDevice::query()->create([
            'name' => 'Pagrindinis',
            'device_id' => '4',
            'is_default' => true,
        ]);
        $customer = Customer::query()->create([
            'name' => 'Asta',
            'surname' => 'Testiene',
            'phone' => '+37060000001',
            'accept_sms' => true,
        ]);
        $visit = $this->visit($admin, $doctor, $cabinet, $customer, $type, '2026-11-19 15:00:00');
        $this->visit($admin, $doctor, $cabinet, $customer, $type, '2026-11-20 15:00:00');

        $confirmed = $this->visit($admin, $doctor, $cabinet, $customer, $type, '2026-11-19 16:00:00');
        $confirmed->update(['customer_informed' => CustomerInformed::Confirmed]);

        $silent = Customer::query()->create([
            'name' => 'Rasa',
            'surname' => 'Tylioji',
            'phone' => '+37060000002',
            'accept_sms' => false,
        ]);
        $this->visit($admin, $doctor, $cabinet, $silent, $type, '2026-11-19 17:00:00');

        $result = app(SmsReminders::class)->send();

        $this->assertSame(1, $result['sent']);
        $this->assertSame(CustomerInformed::SmsSent, $visit->refresh()->customer_informed);
        $this->assertSame(1, SmsMessage::query()->count());

        $message = SmsMessage::query()->first();
        $this->assertSame('g-1', $message->gateway_id);
        $this->assertSame('4', $message->device);
        $this->assertStringContainsString($doctor->displayName(), $message->body);
        $this->assertStringContainsString('2026-11-19 15:00', $message->body);
        $this->assertStringNotContainsString($customer->phone, $message->body);
        $this->assertSame($device->id, SmsDevice::query()->where('is_default', true)->value('id'));

        Http::assertSentCount(1);
    }

    public function test_friday_also_covers_monday(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-11-20 10:00:00', 'Europe/Vilnius'));
        $this->enableGateway();
        [$admin, $doctor, $cabinet] = $this->staff();
        $type = $this->type();
        SmsDevice::query()->create(['name' => 'Pagrindinis', 'device_id' => '4', 'is_default' => true]);
        $customer = Customer::query()->create([
            'name' => 'Asta',
            'surname' => 'Testiene',
            'phone' => '+37060000001',
            'accept_sms' => true,
        ]);

        $saturday = $this->visit($admin, $doctor, $cabinet, $customer, $type, '2026-11-21 09:00:00');
        $monday = $this->visit($admin, $doctor, $cabinet, $customer, $type, '2026-11-23 09:00:00');
        $tuesday = $this->visit($admin, $doctor, $cabinet, $customer, $type, '2026-11-24 09:00:00');

        $result = app(SmsReminders::class)->send();

        $this->assertSame(2, $result['sent']);
        $this->assertSame(CustomerInformed::SmsSent, $saturday->refresh()->customer_informed);
        $this->assertSame(CustomerInformed::SmsSent, $monday->refresh()->customer_informed);
        $this->assertNull($tuesday->refresh()->customer_informed);
    }

    public function test_a_visit_type_can_skip_reminders(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-11-18 10:00:00', 'Europe/Vilnius'));
        $this->enableGateway();
        [$admin, $doctor, $cabinet] = $this->staff();
        $type = $this->type();
        $type->update(['sms_enabled' => false]);
        SmsDevice::query()->create(['name' => 'Pagrindinis', 'device_id' => '4', 'is_default' => true]);
        $customer = Customer::query()->create([
            'name' => 'Asta',
            'surname' => 'Testiene',
            'phone' => '+37060000001',
            'accept_sms' => true,
        ]);
        $this->visit($admin, $doctor, $cabinet, $customer, $type, '2026-11-19 15:00:00');

        $result = app(SmsReminders::class)->send();

        $this->assertSame(0, $result['sent']);
        $this->assertSame(1, $result['skipped']);
        Http::assertNothingSent();
    }

    public function test_taip_confirms_the_visit_and_ne_is_only_recorded(): void
    {
        $this->enableGateway();
        [$admin, $doctor, $cabinet] = $this->staff();
        $type = $this->type();
        $customer = Customer::query()->create([
            'name' => 'Asta',
            'surname' => 'Testiene',
            'phone' => '+37060000001',
            'accept_sms' => true,
        ]);
        $yes = $this->visit($admin, $doctor, $cabinet, $customer, $type, '2026-11-19 15:00:00');
        $no = $this->visit($admin, $doctor, $cabinet, $customer, $type, '2026-11-19 16:00:00');
        $yes->update(['customer_informed' => CustomerInformed::SmsSent]);
        $no->update(['customer_informed' => CustomerInformed::SmsSent]);

        SmsMessage::query()->create([
            'visit_id' => $yes->id,
            'phone' => '+37060000001',
            'body' => 'Primename',
            'device' => '4',
            'gateway_id' => 'yes-1',
            'sent_at' => now()->subHour(),
        ]);
        SmsMessage::query()->create([
            'visit_id' => $no->id,
            'phone' => '37060000002',
            'body' => 'Primename',
            'device' => '5',
            'gateway_id' => 'no-1',
            'sent_at' => now()->subHour(),
        ]);

        Http::fake([
            'https://sms.liumis.com/services/read-messages.php' => function ($request) {
                $device = $request->data()['deviceID'] ?? null;

                if ($device === '5') {
                    return Http::response(['messages' => [[
                        'number' => '+37060000002',
                        'sentDate' => now()->subMinutes(15)->toDateTimeString(),
                        'message' => 'ne',
                    ]]]);
                }

                return Http::response(['messages' => [[
                    'number' => '37060000001',
                    'sentDate' => now()->subMinutes(20)->toDateTimeString(),
                    'message' => 'Taip ',
                ]]]);
            },
        ]);

        $result = app(SmsReplies::class)->check();

        $this->assertSame(1, $result['confirmed']);
        $this->assertSame(1, $result['declined']);
        $this->assertSame(CustomerInformed::Confirmed, $yes->refresh()->customer_informed);
        $this->assertSame(CustomerInformed::SmsSent, $no->refresh()->customer_informed);
        $this->assertSame('ne', SmsMessage::query()->where('visit_id', $no->id)->value('reply'));
    }

    private function setSmsEnabled(bool $enabled): void
    {
        $setting = CompanySetting::query()->first() ?? new CompanySetting([
            'name' => 'UAB "Dantida"',
            'jar' => '144977842',
            'organization_id' => '1000101345',
            'environment' => 'production',
        ]);

        $setting->sms_enabled = $enabled;
        $setting->save();
    }

    private function enableGateway(): void
    {
        config([
            'sms.key' => 'test-key',
            'sms.url' => 'https://sms.liumis.com',
        ]);
        $this->setSmsEnabled(true);

        Http::preventStrayRequests();
        Http::fake([
            'https://sms.liumis.com/services/send.php' => Http::response([
                'messages' => [['groupID' => 'g-1']],
            ]),
        ]);
    }

    /**
     * @return array{0: User, 1: User, 2: User}
     */
    private function staff(): array
    {
        return [
            User::factory()->create(['roles' => [UserRole::Admin]]),
            User::factory()->create(['name' => 'Rūta', 'surname' => 'Gydytoja', 'roles' => [UserRole::Doctor]]),
            User::factory()->create(['roles' => [UserRole::Room]]),
        ];
    }

    private function type(): VisitType
    {
        return VisitType::query()->create([
            'name' => 'Konsultacija',
            'color' => '#336699',
            'default_time' => 30,
        ]);
    }

    private function visit(User $author, User $doctor, User $cabinet, Customer $customer, VisitType $type, string $start): Visit
    {
        return Visit::query()->create([
            'author_id' => $author->id,
            'doctor_id' => $doctor->id,
            'cabinet_id' => $cabinet->id,
            'customer_id' => $customer->id,
            'visit_type_id' => $type->id,
            'visit_starts' => $start,
            'visit_ends' => Carbon::parse($start)->addMinutes(30)->format('Y-m-d H:i:s'),
        ]);
    }
}
