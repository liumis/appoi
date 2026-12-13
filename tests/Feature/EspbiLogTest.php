<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Filament\Resources\Logs\LogResource;
use App\Filament\Resources\Logs\Pages\ListLogs;
use App\Models\Customer;
use App\Models\Log;
use App\Models\User;
use App\Models\Visit;
use App\Models\VisitType;
use App\Services\Espbi\EspbiLogContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class EspbiLogTest extends TestCase
{
    use RefreshDatabase;

    public function test_an_espbi_call_is_logged_without_the_personal_code_or_document_text(): void
    {
        $context = app(EspbiLogContext::class);
        $context->patient = 'Asta Testiene';
        $context->documents = ['e025'];

        $search = $context->call(
            'GET',
            '/Patient?identifier='.rawurlencode('http://esveikata.lt/Identifier/PersonalCode|39001010000'),
            200,
        );
        $sign = $context->call('GET', '/Documents/sign?id=654&personalCode=39001010000&returnUrl=https://app.test/back', 302);
        $part = $context->call('GET', '/Observation/15/_history/2', 200);
        $encoded = json_encode([$search, $sign, $part]);

        $this->assertSame('esveikata_get_patient', $search['action']);
        $this->assertTrue($search['success']);
        $this->assertSame('Asta Testiene', $search['context']['patient']);
        $this->assertSame(['e025'], $search['context']['documents']);
        $this->assertArrayNotHasKey('espbi_id', $search['context']);
        $this->assertSame('esveikata_send_document-sign', $sign['action']);
        $this->assertSame('654', $sign['context']['espbi_id']);
        $this->assertSame('esveikata_get_observation', $part['action']);
        $this->assertSame('15', $part['context']['espbi_id']);
        $this->assertStringNotContainsString('39001010000', $encoded);
        $this->assertStringNotContainsString('returnUrl', $encoded);
        $this->assertStringNotContainsString('Skauda', $encoded);
        $this->assertSame('ESPBI skaitymas: pacientas', LogResource::actionLabel($search['action']));
        $this->assertSame('ESPBI rašymas: pasirašymas', LogResource::actionLabel($sign['action']));
        $this->assertSame('ESPBI skaitymas: stebėjimas', LogResource::actionLabel($part['action']));
    }

    public function test_the_journal_shows_the_patient_and_the_document(): void
    {
        $admin = User::factory()->create(['roles' => [UserRole::Admin]]);
        $customer = Customer::query()->create(['name' => 'Asta', 'surname' => 'Testiene']);
        $doctor = User::factory()->create(['roles' => [UserRole::Doctor]]);
        $cabinet = User::factory()->create(['roles' => [UserRole::Room]]);
        $type = VisitType::query()->create(['name' => 'Atspaudas', 'color' => '#336699', 'default_time' => 30]);
        $visit = Visit::query()->create([
            'author_id' => $admin->id,
            'doctor_id' => $doctor->id,
            'cabinet_id' => $cabinet->id,
            'customer_id' => $customer->id,
            'visit_type_id' => $type->id,
            'visit_starts' => '2026-11-16 08:00:00',
            'visit_ends' => '2026-11-16 09:00:00',
        ]);
        app(EspbiLogContext::class)->forVisit($visit, ['e025', 'diagnosis']);
        $entry = app(EspbiLogContext::class)->call('GET', '/Composition/654', 200);
        $log = Log::query()->create([
            'user_id' => $admin->id,
            'username' => $admin->email,
            'action' => $entry['action'],
            'success' => true,
            'ip' => '127.0.0.1',
            'context' => $entry['context'],
        ]);

        $this->assertSame('Asta Testiene', $log->context['patient']);
        $this->assertSame('Aprašymas, Diagnozė', LogResource::documentName($log));

        $this->actingAs($admin);
        Livewire::test(ListLogs::class)
            ->assertCanSeeTableRecords([$log])
            ->assertSee('Asta Testiene')
            ->assertSee('Aprašymas, Diagnozė')
            ->assertSee('ESPBI skaitymas: dokumentas');
    }
}
