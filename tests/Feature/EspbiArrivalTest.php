<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Filament\Forms\EspbiPersonalCode;
use App\Filament\Pages\Calendar;
use App\Models\Customer;
use App\Models\Log;
use App\Models\User;
use App\Models\Visit;
use App\Models\VisitType;
use App\Services\Espbi\ArrivalService;
use App\Services\Espbi\ClinicalContext;
use App\Services\Espbi\ContextFactory;
use App\Services\Espbi\EspbiClient;
use App\Services\Espbi\EspbiPin;
use App\Services\Espbi\EspbiResponse;
use App\Services\Espbi\PatientDirectory;
use App\Services\Espbi\PatientReferrals;
use App\Services\Espbi\PreviewEncounter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use RuntimeException;
use Tests\TestCase;

class EspbiArrivalTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_visit_form_offers_an_immediate_arrival_and_prefilled_details(): void
    {
        [$admin, $visit] = $this->visit();
        $this->actingAs($admin);

        Livewire::test(Calendar::class)
            ->mountAction('editVisit', ['visit' => $visit->id])
            ->assertMountedActionModalSee('Vizitas: Asta Testiene')
            ->assertMountedActionModalSee('2026-11-19 15:00–17:30')
            ->assertMountedActionModalSee('Atspaudas')
            ->assertMountedActionModalSee('Gauti siuntimus')
            ->assertMountedActionModalSee('Kurti atvykimą ESPBI')
            ->assertMountedActionModalSee('ESPBI PIN')
            ->assertMountedActionModalDontSee('Detaliau')
            ->assertMountedActionModalSee('Dar nesukurtas')
            ->assertMountedActionModalSee('Pagalbos tipas')
            ->assertMountedActionModalSee('Atvykimo įvykis')
            ->assertMountedActionModalSee('Atvykimo tipas')
            ->assertMountedActionModalSee('Aptarnavimo būdas')
            ->assertSchemaStateSet([
                'help_type' => 'planned',
                'event_class' => 'ambulatory',
                'encounter_type' => null,
                'service_reason' => null,
            ])
            ->mountAction('cancel')
            ->assertMountedActionModalSee('Uždaryti vizitą?')
            ->assertMountedActionModalSee('Neišsaugoti pakeitimai bus prarasti.')
            ->assertMountedActionModalSee('Grįžti')
            ->callMountedAction()
            ->assertActionNotMounted();
    }

    public function test_creating_an_arrival_stores_the_date_and_writes_a_log(): void
    {
        [$admin, $visit] = $this->visit(null, '1152960501');
        $this->actingAs($admin);
        EspbiPersonalCode::rememberForCustomer($visit->customer_id, '39001010000');
        $this->mockArrival();

        Livewire::test(Calendar::class)
            ->mountAction('editVisit', ['visit' => $visit->id])
            ->set('mountedActions.0.data.espbi_personal_code_arrival', '39001010000')
            ->set('mountedActions.0.data.espbi_pin', '0000')
            ->callFormComponentAction('espbiArrivalActions', 'createEspbiArrival', [], [], 'mountedActionSchema0')
            ->assertSchemaStateSet([
                'espbi_personal_code_arrival' => '39001010000',
                'espbi_personal_code_e025' => '39001010000',
                'espbi_personal_code_diagnosis' => '39001010000',
                'espbi_personal_code_referral' => '39001010000',
                'espbi_personal_code_prescription' => '39001010000',
                'espbi_personal_code_sign' => '39001010000',
                'espbi_pin' => null,
            ]);

        $this->assertSame([], EspbiPersonalCode::customerCodes());

        $visit->refresh();

        $this->assertNotNull($visit->espbi_arrived_at);
        $this->assertSame('Encounter/99/_history/1', $visit->espbi_encounter_ref);

        $log = Log::query()->where('action', Log::ACTION_ESVEIKATA_ARRIVAL_CREATE)->first();
        $this->assertNotNull($log);
        $this->assertTrue($log->success);
        $this->assertSame($admin->id, $log->user_id);
        $this->assertSame($visit->id, $log->context['visit_id']);
        $this->assertSame('planned', $log->context['help_type']);
        $this->assertSame('ambulatory', $log->context['event_class']);
        $this->assertSame('Encounter/99/_history/1', $log->context['encounter']);
        $this->assertArrayNotHasKey('personal_code', $log->context);
        $this->assertStringNotContainsString('0000', (string) json_encode($log->context));
        $this->assertNull($visit->customer->personal_code);
    }

    public function test_a_personal_code_stays_on_the_open_card_and_disappears_when_it_closes(): void
    {
        [$admin, $visit] = $this->visit();
        $this->actingAs($admin);
        EspbiPersonalCode::rememberForCustomer($visit->customer_id, '39001010000');
        $updatedAt = $visit->updated_at?->format('Y-m-d H:i:s');
        $empty = [
            'espbi_personal_code_arrival' => null,
            'espbi_personal_code_e025' => null,
            'espbi_personal_code_diagnosis' => null,
            'espbi_personal_code_referral' => null,
            'espbi_personal_code_prescription' => null,
            'espbi_personal_code_sign' => null,
        ];

        Livewire::test(Calendar::class)
            ->mountAction('editVisit', ['visit' => $visit->id])
            ->assertSchemaStateSet($empty)
            ->set('mountedActions.0.data.espbi_personal_code_arrival', '50001010000')
            ->assertSchemaStateSet([
                'espbi_personal_code_arrival' => '50001010000',
                'espbi_personal_code_e025' => '50001010000',
                'espbi_personal_code_diagnosis' => '50001010000',
                'espbi_personal_code_referral' => '50001010000',
                'espbi_personal_code_prescription' => '50001010000',
                'espbi_personal_code_sign' => '50001010000',
            ])
            ->fillForm([
                'e025_complaint' => 'Skauda',
                'e025_anamnesis' => 'Vakar',
                'e025_objective' => 'Kariesas',
                'e025_treatment' => 'Plomba',
                'e025_recommendations' => 'Kontrolė',
            ]);

        $this->assertSame($updatedAt, $visit->refresh()->updated_at?->format('Y-m-d H:i:s'));
        $this->assertSame('39001010000', EspbiPersonalCode::customerCodes()[(string) $visit->customer_id]);

        Livewire::test(Calendar::class)
            ->mountAction('editVisit', ['visit' => $visit->id])
            ->assertSchemaStateSet($empty)
            ->fillForm([
                'espbi_personal_code_diagnosis' => '50001010000',
                'e025_complaint' => 'Skauda',
                'e025_anamnesis' => 'Vakar',
                'e025_objective' => 'Kariesas',
                'e025_treatment' => 'Plomba',
                'e025_recommendations' => 'Kontrolė',
            ])
            ->callMountedAction();

        $visit->refresh();

        $this->assertSame('Skauda', $visit->e025_complaint);
        $this->assertNull($visit->customer->refresh()->personal_code);
        $this->assertFalse(array_key_exists('personal_code', $visit->getAttributes()));
        $this->assertSame('39001010000', EspbiPersonalCode::customerCodes()[(string) $visit->customer_id]);

        Livewire::test(Calendar::class)
            ->mountAction('editVisit', ['visit' => $visit->id])
            ->assertSchemaStateSet($empty);
    }

    public function test_a_missing_identity_is_logged_and_does_not_call_espbi(): void
    {
        [$admin, $visit] = $this->visit();
        $this->actingAs($admin);

        $arrival = $this->createMock(ArrivalService::class);
        $arrival->expects($this->never())->method('create');
        $this->app->instance(ArrivalService::class, $arrival);

        Livewire::test(Calendar::class)
            ->mountAction('editVisit', ['visit' => $visit->id])
            ->callFormComponentAction('espbiArrivalActions', 'createEspbiArrival', [], [], 'mountedActionSchema0');

        $visit->refresh();

        $this->assertNull($visit->espbi_arrived_at);

        $log = Log::query()->where('action', Log::ACTION_ESVEIKATA_ARRIVAL_CREATE)->first();
        $this->assertNotNull($log);
        $this->assertFalse($log->success);
        $this->assertStringContainsString('asmens kodą', $log->context['error']);
        $this->assertStringContainsString('specialisto numerio', $log->context['error']);
        $this->assertStringContainsString(EspbiPin::MISSING, $log->context['error']);
    }

    public function test_a_wrong_pin_is_not_sent_and_is_not_logged(): void
    {
        [$admin, $visit] = $this->visit(null, '1152960501');
        $this->actingAs($admin);
        EspbiPersonalCode::rememberForCustomer($visit->customer_id, '39001010000');

        $arrival = $this->createMock(ArrivalService::class);
        $arrival->expects($this->never())->method('create');
        $this->app->instance(ArrivalService::class, $arrival);

        Livewire::test(Calendar::class)
            ->mountAction('editVisit', ['visit' => $visit->id])
            ->set('mountedActions.0.data.espbi_personal_code_arrival', '39001010000')
            ->set('mountedActions.0.data.espbi_pin', '1111')
            ->callFormComponentAction('espbiArrivalActions', 'createEspbiArrival', [], [], 'mountedActionSchema0')
            ->assertNotified('Atvykimo sukurti nepavyko.')
            ->assertSchemaStateSet([
                'espbi_personal_code_arrival' => '39001010000',
                'espbi_pin' => null,
            ]);

        $this->assertNull($visit->refresh()->espbi_arrived_at);
        $this->assertSame('39001010000', EspbiPersonalCode::customerCodes()[(string) $visit->customer_id]);

        $log = Log::query()->where('action', Log::ACTION_ESVEIKATA_ARRIVAL_CREATE)->first();
        $this->assertNotNull($log);
        $this->assertFalse($log->success);
        $this->assertSame(EspbiPin::WRONG, $log->context['error']);
        $this->assertStringNotContainsString('1111', (string) json_encode($log->context));
    }

    public function test_a_doctor_without_a_pin_cannot_create_an_arrival(): void
    {
        [$admin, $visit] = $this->visit(null, '1152960501');
        $visit->doctor->espbi_pin = null;
        $visit->doctor->save();
        $this->actingAs($admin);

        $arrival = $this->createMock(ArrivalService::class);
        $arrival->expects($this->never())->method('create');
        $this->app->instance(ArrivalService::class, $arrival);

        Livewire::test(Calendar::class)
            ->mountAction('editVisit', ['visit' => $visit->id])
            ->set('mountedActions.0.data.espbi_personal_code_arrival', '39001010000')
            ->set('mountedActions.0.data.espbi_pin', '0000')
            ->callFormComponentAction('espbiArrivalActions', 'createEspbiArrival', [], [], 'mountedActionSchema0');

        $this->assertNull($visit->refresh()->espbi_arrived_at);

        $log = Log::query()->where('action', Log::ACTION_ESVEIKATA_ARRIVAL_CREATE)->first();
        $this->assertNotNull($log);
        $this->assertSame(EspbiPin::ABSENT, $log->context['error']);
    }

    public function test_five_wrong_pins_lock_the_arrival_even_when_the_next_pin_is_right(): void
    {
        [$admin, $visit] = $this->visit(null, '1152960501');
        $this->actingAs($admin);
        $doctor = $visit->doctor;
        $pins = app(EspbiPin::class);

        for ($attempt = 0; $attempt < 4; $attempt++) {
            try {
                $pins->check($doctor, '1111');
                $this->fail('Neteisingas PIN turi būti atmestas.');
            } catch (RuntimeException $exception) {
                $this->assertSame(EspbiPin::WRONG, $exception->getMessage());
            }
        }

        try {
            $pins->check($doctor, '1111');
            $this->fail('Penktas bandymas turi užrakinti.');
        } catch (RuntimeException $exception) {
            $this->assertSame(EspbiPin::LOCKED, $exception->getMessage());
        }

        $arrival = $this->createMock(ArrivalService::class);
        $arrival->expects($this->never())->method('create');
        $this->app->instance(ArrivalService::class, $arrival);

        Livewire::test(Calendar::class)
            ->mountAction('editVisit', ['visit' => $visit->id])
            ->set('mountedActions.0.data.espbi_personal_code_arrival', '39001010000')
            ->set('mountedActions.0.data.espbi_pin', '0000')
            ->callFormComponentAction('espbiArrivalActions', 'createEspbiArrival', [], [], 'mountedActionSchema0')
            ->assertSchemaStateSet(['espbi_pin' => null]);

        $this->assertNull($visit->refresh()->espbi_arrived_at);

        $log = Log::query()->where('action', Log::ACTION_ESVEIKATA_ARRIVAL_CREATE)->first();
        $this->assertNotNull($log);
        $this->assertSame(EspbiPin::LOCKED, $log->context['error']);
        $this->assertStringNotContainsString('0000', (string) json_encode($log->context));

        Carbon::setTestNow(now()->addMinutes(16));

        try {
            $pins->check($doctor->refresh(), '0000');
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_an_existing_arrival_is_not_sent_again(): void
    {
        [$admin, $visit] = $this->visit(null, '1152960501');
        $visit->update([
            'espbi_arrived_at' => '2026-11-21 09:00:00',
            'espbi_encounter_ref' => 'Encounter/5/_history/1',
        ]);
        $this->actingAs($admin);

        $arrival = $this->createMock(ArrivalService::class);
        $arrival->expects($this->never())->method('create');
        $this->app->instance(ArrivalService::class, $arrival);

        Livewire::test(Calendar::class)
            ->mountAction('editVisit', ['visit' => $visit->id])
            ->assertMountedActionModalSee('Sukurta 2026-11-21 09:00')
            ->assertMountedActionModalDontSee('Kurti atvykimą ESPBI')
            ->assertMountedActionModalDontSee('Pagalbos tipas');

        $visit->refresh();
        $this->assertSame('Encounter/5/_history/1', $visit->espbi_encounter_ref);
        $this->assertSame(0, Log::query()->count());
    }

    public function test_an_arrival_can_be_previewed_from_espbi_without_storing_the_text(): void
    {
        [$admin, $visit] = $this->visit(null, '1152960501');
        $visit->update([
            'espbi_arrived_at' => '2026-11-22 15:15:20',
            'espbi_encounter_ref' => 'Encounter/99/_history/1',
        ]);
        $this->actingAs($admin);

        $xml = <<<'XML'
<Encounter xmlns="http://hl7.org/fhir">
    <extension url="http://esveikata.lt/Profile/ltnhr-encounter#serviceType">
        <valueCodeableConcept><coding><code value="planned"/><display value="Planinė pagalba"/></coding></valueCodeableConcept>
    </extension>
    <identifier><system value="http://esveikata.lt/Identifier/PersonalCode"/><value value="39001010000"/></identifier>
    <status value="in progress"/>
    <class value="ambulatory"/>
    <type><coding><display value="Pagal siuntimą"/></coding></type>
    <period><start value="2026-11-22T15:15:00+02:00"/></period>
</Encounter>
XML;
        $client = $this->createMock(EspbiClient::class);
        $client->expects($this->once())
            ->method('get')
            ->with('/Encounter/99', '1152960501')
            ->willReturn(new EspbiResponse(200, '', $xml));
        $this->app->instance(PreviewEncounter::class, new PreviewEncounter($client));

        Livewire::test(Calendar::class)
            ->mountAction('editVisit', ['visit' => $visit->id])
            ->assertMountedActionModalSee('Peržiūrėti')
            ->assertMountedActionModalDontSee('Kurti atvykimą ESPBI')
            ->callFormComponentAction('espbiArrivalPreview', 'previewEspbiArrival', [], [], 'mountedActionSchema0')
            ->assertMountedActionModalSee('Būsena: Vyksta')
            ->assertMountedActionModalSee('Klasė: Ambulatorinis apsilankymas')
            ->assertMountedActionModalSee('Pagalbos tipas: Planinė pagalba')
            ->assertMountedActionModalDontSee('39001010000');

        $visit->refresh();
        $this->assertSame('Encounter/99/_history/1', $visit->espbi_encounter_ref);
        $this->assertStringNotContainsString('Planinė pagalba', json_encode($visit->getAttributes()));

        $log = Log::query()->where('action', Log::ACTION_ESVEIKATA_ENCOUNTER_GET)->first();
        $this->assertNotNull($log);
        $this->assertTrue($log->success);
        $this->assertSame($admin->id, $log->user_id);
        $this->assertSame($visit->id, $log->context['visit_id']);
        $this->assertSame('99', $log->context['espbi_id']);
        $this->assertStringNotContainsString('39001010000', json_encode($log->context));
        $this->assertStringNotContainsString('Planinė pagalba', json_encode($log->context));
    }

    public function test_e025_text_is_saved_with_the_visit(): void
    {
        [$admin, $visit] = $this->visit();
        $this->actingAs($admin);

        Livewire::test(Calendar::class)
            ->mountAction('editVisit', ['visit' => $visit->id])
            ->assertMountedActionModalSee('Vizitas')
            ->assertMountedActionModalSee('Atvykimas')
            ->assertMountedActionModalSee('Aprašymas')
            ->assertMountedActionModalSee('Diagnozė')
            ->fillForm([
                'e025_complaint' => 'Skauda dantį',
                'e025_anamnesis' => 'Skausmas nuo vakar',
                'e025_objective' => 'Kariesas 36',
                'e025_treatment' => 'Plomba',
                'e025_recommendations' => 'Kontrolė po metų',
                'e025_remarks' => 'Pacientas skuba',
            ])
            ->callMountedAction()
            ->assertActionMounted('editVisit');

        $visit->refresh();

        $this->assertSame('Skauda dantį', $visit->e025_complaint);
        $this->assertSame('Skausmas nuo vakar', $visit->e025_anamnesis);
        $this->assertSame('Kariesas 36', $visit->e025_objective);
        $this->assertNull($visit->e025_plan);
        $this->assertNull($visit->e025_tests);
        $this->assertSame('Plomba', $visit->e025_treatment);
        $this->assertSame('Kontrolė po metų', $visit->e025_recommendations);
        $this->assertSame('Pacientas skuba', $visit->e025_remarks);
    }

    public function test_diagnosis_is_saved_with_the_visit(): void
    {
        [$admin, $visit] = $this->visit();
        $this->actingAs($admin);

        Livewire::test(Calendar::class)
            ->mountAction('editVisit', ['visit' => $visit->id])
            ->fillForm([
                'diagnosis_code' => 'K02.1',
                'diagnosis_type' => 'primary',
                'diagnosis_status' => '55561003',
                'diagnosis_verification' => 'confirmed',
                'diagnosis_date' => '2026-11-21',
                'diagnosis_notes' => '36 dantis',
            ])
            ->callMountedAction();

        $visit->refresh();

        $this->assertSame('K02.1', $visit->diagnosis_code);
        $this->assertSame('primary', $visit->diagnosis_type);
        $this->assertSame('55561003', $visit->diagnosis_status);
        $this->assertSame('confirmed', $visit->diagnosis_verification);
        $this->assertNull($visit->diagnosis_severity);
        $this->assertSame('2026-11-21', $visit->diagnosis_date->toDateString());
        $this->assertSame('36 dantis', $visit->diagnosis_notes);
        $this->assertNull($visit->diagnosis_circumstances);
    }

    public function test_referral_is_saved_with_the_visit(): void
    {
        [$admin, $visit] = $this->visit();
        $this->actingAs($admin);

        Livewire::test(Calendar::class)
            ->mountAction('editVisit', ['visit' => $visit->id])
            ->assertMountedActionModalSee('Siuntimas')
            ->fillForm([
                'referral_type' => '226101',
                'referral_note' => 'Konsultacija dėl 36 danties',
            ])
            ->callMountedAction();

        $visit->refresh();

        $this->assertSame('226101', $visit->referral_type);
        $this->assertSame('Konsultacija dėl 36 danties', $visit->referral_note);
    }

    public function test_prescription_is_saved_with_the_visit(): void
    {
        [$admin, $visit] = $this->visit();
        $this->actingAs($admin);

        Livewire::test(Calendar::class)
            ->mountAction('editVisit', ['visit' => $visit->id])
            ->assertMountedActionModalSee('Receptas')
            ->fillForm([
                'prescription_type' => 'kp',
                'prescription_name' => 'Chlorheksidino tirpalas',
                'prescription_dosage' => 'Skalauti 2 kartus per dieną',
            ])
            ->callMountedAction();

        $visit->refresh();

        $this->assertSame('kp', $visit->prescription_type);
        $this->assertSame('Chlorheksidino tirpalas', $visit->prescription_name);
        $this->assertSame('Skalauti 2 kartus per dieną', $visit->prescription_dosage);
        $this->assertNull($visit->prescription_substance);
    }

    public function test_saving_the_visit_keeps_the_arrival(): void
    {
        [$admin, $visit] = $this->visit();
        $visit->update([
            'espbi_arrived_at' => '2026-11-21 09:00:00',
            'espbi_encounter_ref' => 'Encounter/5/_history/1',
        ]);
        $this->actingAs($admin);

        Livewire::test(Calendar::class)
            ->mountAction('editVisit', ['visit' => $visit->id])
            ->callMountedAction();

        $visit->refresh();
        $this->assertSame('2026-11-21 09:00:00', $visit->espbi_arrived_at->format('Y-m-d H:i:s'));
        $this->assertSame('Encounter/5/_history/1', $visit->espbi_encounter_ref);
    }

    public function test_valid_referrals_can_be_chosen_without_creating_an_arrival(): void
    {
        [$admin, $visit] = $this->visit(null, '1152960501');
        $this->actingAs($admin);
        $referrals = $this->createMock(PatientReferrals::class);
        $referrals->expects($this->once())
            ->method('valid')
            ->with('39001010000', '1152960501')
            ->willReturn([[
                'ref' => 'Order/55/_history/2',
                'date' => '2026-11-01',
                'target' => 'Odontologas',
                'status' => 'pending',
                'label' => '2026-11-01 · Odontologas · laukia',
            ]]);
        $this->app->instance(PatientReferrals::class, $referrals);

        Livewire::test(Calendar::class)
            ->mountAction('editVisit', ['visit' => $visit->id])
            ->set('mountedActions.0.data.espbi_personal_code_arrival', '39001010000')
            ->callFormComponentAction('espbiArrivalActions', 'fetchEspbiReferrals', [], [], 'mountedActionSchema0')
            ->assertNotified('Rasta siuntimų: 1.')
            ->assertSchemaStateSet(['espbi_referral_id' => null])
            ->set('mountedActions.0.data.espbi_referral_id', 'Order/55/_history/2')
            ->assertSchemaStateSet(['encounter_type' => 'by_order']);

        $visit->refresh();
        $this->assertNull($visit->espbi_arrived_at);
        $this->assertSame(0, Log::query()->where('action', Log::ACTION_ESVEIKATA_ARRIVAL_CREATE)->count());
    }

    public function test_only_open_recent_referrals_are_listed(): void
    {
        $patients = $this->createMock(PatientDirectory::class);
        $patients->method('findByPersonalCode')->willReturn([
            'id' => '42',
            'name' => 'Asta',
            'birth' => '',
            'ref' => 'Patient/42',
        ]);
        $feed = <<<'XML'
<feed>
  <entry><id>Order/55/_history/2</id><content><Order xmlns="http://hl7.org/fhir"><extension url="http://esveikata.lt/Profile/ltnhr-order#targetQualification"><valueCodeableConcept><coding><display value="Odontologas"/></coding></valueCodeableConcept></extension><date value="2026-11-01T10:00:00"/></Order></content></entry>
  <entry><id>Order/56/_history/1</id><content><Order xmlns="http://hl7.org/fhir"><date value="2026-11-02"/></Order></content></entry>
  <entry><id>Order/57/_history/1</id><content><Order xmlns="http://hl7.org/fhir"><date value="2025-01-01"/></Order></content></entry>
</feed>
XML;
        $client = $this->createMock(EspbiClient::class);
        $client->method('get')->willReturnCallback(function (string $path) use ($feed): EspbiResponse {
            if (str_starts_with($path, '/Order?')) {
                return new EspbiResponse(200, '', $feed);
            }

            $body = str_contains($path, '56')
                ? '<OrderResponse xmlns="http://hl7.org/fhir"><code value="complete"/></OrderResponse>'
                : '<OrderResponse xmlns="http://hl7.org/fhir"><code value="pending"/></OrderResponse>';

            return new EspbiResponse(200, '', $body);
        });

        $rows = (new PatientReferrals($client, $patients))->valid('39001010000', '1152960501');

        $this->assertSame(['Order/55/_history/2'], array_column($rows, 'ref'));
        $this->assertSame('2026-11-01 · Odontologas · laukia', $rows[0]['label']);
    }

    public function test_an_arrival_by_referral_points_at_the_chosen_order(): void
    {
        $context = $this->createMock(ContextFactory::class);
        $context->method('open')->willReturn(new ClinicalContext('42', 'Patient/42/_history/1', 'Practitioner/1152960501/_history/1', 'Organization/1/_history/1', '226101', 'Odontologas', '', ''));
        $client = $this->createMock(EspbiClient::class);
        $client->expects($this->once())
            ->method('post')
            ->with('', '1152960501', $this->callback(function (string $body): bool {
                return str_contains($body, '<code value="by_order"/>')
                    && str_contains($body, '<indication><reference value="Order/55/_history/2"/></indication>')
                    && ! str_contains($body, 'by_paper_order');
            }))
            ->willReturn(new EspbiResponse(201, "Location: Encounter/9/_history/1\r\n", ''));

        $created = (new ArrivalService($client, $context))->create('39001010000', '1152960501', 'planned', 'ambulatory', 'by_order', '', 'Order/55/_history/2');

        $this->assertSame('Encounter/9/_history/1', $created->created('Encounter'));

        $client = $this->createMock(EspbiClient::class);
        $client->expects($this->never())->method('post');
        $arrival = new ArrivalService($client, $context);

        $this->expectExceptionMessage('Popierinis siuntimas šioje formoje nekuriamas.');
        $arrival->create('39001010000', '1152960501', 'planned', 'ambulatory', 'by_paper_order');
    }

    private function mockArrival(): void
    {
        $arrival = $this->createMock(ArrivalService::class);
        $arrival->expects($this->once())
            ->method('create')
            ->with('39001010000', '1152960501', 'planned', 'ambulatory', '', '', '')
            ->willReturn(new EspbiResponse(201, "Location: Encounter/99/_history/1\r\n", ''));
        $this->app->instance(ArrivalService::class, $arrival);
    }

    /**
     * @return array{0: User, 1: Visit}
     */
    private function visit(?string $personalCode = null, ?string $practitionerId = null): array
    {
        $admin = User::factory()->create(['roles' => [UserRole::Admin]]);
        $doctor = User::factory()->create([
            'roles' => [UserRole::Doctor],
            'espbi_practitioner_id' => $practitionerId,
            'espbi_pin' => '0000',
        ]);
        $cabinet = User::factory()->create(['roles' => [UserRole::Room]]);
        $customer = Customer::query()->create([
            'name' => 'Asta',
            'surname' => 'Testiene',
            'personal_code' => $personalCode,
        ]);
        $type = VisitType::query()->create(['name' => 'Atspaudas', 'color' => '#336699', 'default_time' => 30]);
        $visit = Visit::query()->create([
            'author_id' => $admin->id,
            'doctor_id' => $doctor->id,
            'cabinet_id' => $cabinet->id,
            'customer_id' => $customer->id,
            'visit_type_id' => $type->id,
            'visit_starts' => '2026-11-19 15:00:00',
            'visit_ends' => '2026-11-19 17:30:00',
        ]);

        return [$admin, $visit];
    }
}
