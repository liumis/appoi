<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Filament\Forms\EspbiPersonalCode;
use App\Filament\Pages\Calendar;
use App\Filament\Resources\Visits\Pages\EditVisit;
use App\Filament\Resources\Visits\VisitResource;
use App\Models\Customer;
use App\Models\Log;
use App\Models\User;
use App\Models\Visit;
use App\Models\VisitType;
use App\Services\Espbi\CompositionPreview;
use App\Services\Espbi\DocumentSigner;
use App\Services\Espbi\EspbiClient;
use App\Services\Espbi\EspbiResponse;
use App\Services\Espbi\PrescriptionDocument;
use App\Services\Espbi\PreviewSignedDocument;
use App\Services\Espbi\ReferralDocument;
use App\Services\Espbi\SignVisitDocuments;
use App\Services\Espbi\VisitDocument;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class EspbiSigningTest extends TestCase
{
    use RefreshDatabase;

    public function test_unsigned_documents_are_listed_and_a_signed_one_keeps_only_the_date_and_identifier(): void
    {
        [$admin, $visit] = $this->visit();
        $visit->update([
            'e025_complaint' => 'Skauda',
            'e025_anamnesis' => 'Vakar',
            'e025_objective' => 'Kariesas',
            'e025_treatment' => 'Plomba',
            'referral_type' => '226101',
            'referral_note' => 'Konsultacija dėl 36 danties',
        ]);
        $this->actingAs($admin);
        EspbiPersonalCode::rememberForCustomer($visit->customer_id, '39001010000');
        $this->mockReferralSigning();

        Livewire::test(Calendar::class)
            ->mountAction('editVisit', ['visit' => $visit->id])
            ->assertMountedActionModalSee('Pasirašymas')
            ->assertMountedActionModalSee('Nepasirašyti dokumentai')
            ->assertMountedActionModalSee('Aprašymas')
            ->assertMountedActionModalSee('Skauda')
            ->assertMountedActionModalDontSee('Nusiskundimai:')
            ->assertMountedActionModalSee('Siuntimas')
            ->assertMountedActionModalSee('Gydytojas odontologas')
            ->assertMountedActionModalDontSee('E027:')
            ->assertMountedActionModalSee('Pasirašyti')
            ->fillForm([
                'espbi_personal_code_sign' => '39001010000',
                'espbi_to_sign' => ['referral'],
            ])
            ->callFormComponentAction('espbiSignActions', 'signEspbiDocuments', [], [], 'mountedActionSchema0')
            ->assertRedirect('https://gosign.test/sign');

        $visit->refresh();
        $this->assertSame('321', $visit->referral_espbi_id);
        $this->assertNull($visit->referral_signed_at);
        $this->assertSame('Konsultacija dėl 36 danties', $visit->referral_note);
        $this->assertSame('Skauda', $visit->e025_complaint);

        $this->get(route('espbi.sign.return', $visit))
            ->assertRedirect(VisitResource::getUrl('edit', ['record' => $visit]));

        $visit->refresh();
        $this->assertSame('321', $visit->referral_espbi_id);
        $this->assertNotNull($visit->referral_signed_at);
        $this->assertNull($visit->referral_note);
        $this->assertNull($visit->referral_type);
        $this->assertSame('Skauda', $visit->e025_complaint);

        $sent = Log::query()->where('action', Log::ACTION_ESVEIKATA_DOCUMENT_SEND)->first();
        $signed = Log::query()->where('action', Log::ACTION_ESVEIKATA_DOCUMENT_SIGN)->where('success', true)->latest('id')->first();
        $this->assertNotNull($sent);
        $this->assertSame(['referral'], $sent->context['documents']);
        $this->assertSame('321', $sent->context['espbi_id']);
        $this->assertNotNull($signed);
        $this->assertSame('signed', $signed->context['phase']);
        $this->assertSame('321', $signed->context['espbi_id']);
        $encoded = json_encode($sent->context).json_encode($signed->context);
        $this->assertStringNotContainsString('Skauda', $encoded);
        $this->assertStringNotContainsString('Konsultacija', $encoded);
        $this->assertStringNotContainsString('39001010000', $encoded);
        $this->assertSame([], EspbiPersonalCode::customerCodes());

        Livewire::test(Calendar::class)
            ->mountAction('editVisit', ['visit' => $visit->id])
            ->assertMountedActionModalSee('Sukurta '.$visit->referral_signed_at->timezone(config('app.timezone'))->format('Y-m-d H:i:s').', ESPBI ID 321')
            ->assertMountedActionModalDontSee('Konsultacija dėl 36 danties')
            ->callMountedAction();

        $visit->refresh();
        $this->assertNull($visit->referral_note);
        $this->assertSame('321', $visit->referral_espbi_id);
        $this->assertSame('Skauda', $visit->e025_complaint);
    }

    public function test_signing_the_description_removes_the_description_and_the_diagnosis(): void
    {
        [$admin, $visit] = $this->visit();
        $visit->update([
            'e025_complaint' => 'Skauda',
            'e025_anamnesis' => 'Vakar',
            'e025_objective' => 'Kariesas',
            'e025_treatment' => 'Plomba',
            'e025_recommendations' => 'Kontrolė',
            'diagnosis_code' => 'K02.1',
            'diagnosis_type' => 'primary',
            'diagnosis_status' => '55561003',
            'diagnosis_verification' => 'confirmed',
            'diagnosis_date' => '2026-11-22',
            'diagnosis_notes' => '36 dantis',
        ]);
        $this->actingAs($admin);

        $visits = $this->createMock(VisitDocument::class);
        $visits->expects($this->once())
            ->method('create')
            ->with('39001010000', '1152960501', $this->anything(), $this->callback(
                fn (array $diagnosis): bool => $diagnosis['code'] === 'K02.1' && $diagnosis['notes'] === '36 dantis',
            ))
            ->willReturn(new EspbiResponse(201, "Location: Composition/654/_history/1\r\n", ''));
        $this->app->instance(VisitDocument::class, $visits);
        $this->app->instance(ReferralDocument::class, $this->createMock(ReferralDocument::class));
        $this->app->instance(PrescriptionDocument::class, $this->createMock(PrescriptionDocument::class));
        $signer = $this->createMock(DocumentSigner::class);
        $signer->expects($this->once())->method('start')
            ->with('654', '1152960501', '', $this->anything())
            ->willReturn([
                'url' => 'https://gosign.test/e025',
                'transactionId' => '777',
            ]);
        $signer->expects($this->once())->method('confirm')->willReturn(new EspbiResponse(200, '', ''));
        $this->app->instance(DocumentSigner::class, $signer);

        $url = app(SignVisitDocuments::class)->begin($visit, ['e025'], [], '39001010000');
        $this->assertSame('https://gosign.test/e025', $url);
        $this->assertNull(app(SignVisitDocuments::class)->complete($visit->refresh()));

        $visit->refresh();
        $this->assertSame('654', $visit->e025_espbi_id);
        $this->assertSame('654', $visit->diagnosis_espbi_id);
        $this->assertNotNull($visit->e025_signed_at);
        $this->assertNotNull($visit->diagnosis_signed_at);
        $this->assertNull($visit->e025_complaint);
        $this->assertNull($visit->e025_recommendations);
        $this->assertNull($visit->diagnosis_code);
        $this->assertNull($visit->diagnosis_notes);
        $this->assertNull($visit->diagnosis_date);

        $log = Log::query()->where('action', Log::ACTION_ESVEIKATA_DOCUMENT_SIGN)->where('success', true)->latest('id')->first();
        $this->assertSame(['e025', 'diagnosis'], $log->context['documents']);
        $this->assertStringNotContainsString('36 dantis', json_encode($log->context));
    }

    public function test_signed_document_text_is_shown_from_espbi_and_not_stored(): void
    {
        [$admin, $visit] = $this->visit();
        $visit->update([
            'e025_espbi_id' => '654',
            'e025_signed_at' => '2026-11-22 15:15:20',
            'diagnosis_espbi_id' => '654',
            'diagnosis_signed_at' => '2026-11-22 15:15:20',
        ]);
        $this->actingAs($admin);

        $xml = <<<'XML'
<feed>
    <entry><content><Observation xmlns="http://hl7.org/fhir"><name><coding><code value="75322-8"/></coding></name><valueString value="Skauda"/></Observation></content></entry>
    <entry><content><Condition xmlns="http://hl7.org/fhir"><extension url="http://esveikata.lt/Profile/ltnhr-condition#diagnosisType"><valueCodeableConcept><coding><display value="Pagrindinė"/></coding></valueCodeableConcept></extension><code><coding><system value="http://esveikata.lt/classifiers/TLK-10-AM"/><code value="K02.1"/><display value="Dentino kariesas"/></coding></code><notes value="36 dantis"/></Condition></content></entry>
</feed>
XML;
        $this->assertSame('TLK-10-AM: K02.1 Dentino kariesas'."\n".'Tipas: Pagrindinė'."\n".'Detalus aprašymas: 36 dantis', CompositionPreview::text($xml, 'diagnosis'));

        $client = $this->createMock(EspbiClient::class);
        $client->expects($this->once())
            ->method('get')
            ->with('/Composition/654/$document', '1152960501')
            ->willReturn(new EspbiResponse(200, '', $xml));
        $this->app->instance(PreviewSignedDocument::class, new PreviewSignedDocument($client));

        Livewire::test(Calendar::class)
            ->mountAction('editVisit', ['visit' => $visit->id])
            ->assertMountedActionModalSee('Sukurta 2026-11-22 15:15:20, ESPBI ID 654')
            ->assertMountedActionModalSee('Gauti duomenis iš ESPBI')
            ->callFormComponentAction('espbiFetche025', 'fetchEspbie025', [], [], 'mountedActionSchema0')
            ->assertSchemaStateSet([
                'e025_espbi_view' => 'Nusiskundimai: Skauda',
            ]);

        $visit->refresh();
        $this->assertNull($visit->e025_complaint);
        $this->assertNull($visit->diagnosis_notes);
        $this->assertSame('654', $visit->e025_espbi_id);

        $log = Log::query()->where('action', Log::ACTION_ESVEIKATA_DOCUMENT_GET)->first();
        $this->assertNotNull($log);
        $this->assertTrue($log->success);
        $this->assertSame($admin->id, $log->user_id);
        $this->assertSame('e025', $log->context['document']);
        $this->assertSame('654', $log->context['espbi_id']);
        $this->assertSame('Asta Testiene', $log->context['patient']);
        $this->assertSame($visit->customer_id, $log->context['customer_id']);
        $this->assertStringNotContainsString('Skauda', json_encode($log->context));
        $this->assertStringNotContainsString('36 dantis', json_encode($log->context));
    }

    public function test_signed_description_text_is_loaded_from_referenced_observations(): void
    {
        [$admin, $visit] = $this->visit();
        $visit->update([
            'e025_espbi_id' => '654',
            'e025_signed_at' => '2026-11-22 15:15:20',
            'diagnosis_espbi_id' => '654',
            'diagnosis_signed_at' => '2026-11-22 15:15:20',
        ]);
        $this->actingAs($admin);

        $composition = <<<'XML'
<Composition xmlns="http://hl7.org/fhir">
    <section><code><coding><code value="75322-8"/></coding></code><content><reference value="Observation/5/_history/1"/></content></section>
    <section><code><coding><code value="11535-2"/></coding></code><content><reference value="List/8/_history/1"/></content></section>
</Composition>
XML;
        $observation = <<<'XML'
<Observation xmlns="http://hl7.org/fhir"><name><coding><code value="75322-8"/></coding></name><valueString value="Skauda"/></Observation>
XML;
        $list = <<<'XML'
<List xmlns="http://hl7.org/fhir"><entry><item><reference value="Condition/9/_history/1"/></item></entry></List>
XML;
        $condition = <<<'XML'
<Condition xmlns="http://hl7.org/fhir">
    <code><coding><system value="http://esveikata.lt/classifiers/TLK-10-AM"/>
        <code value="K02.1"/>
        <display value="Dentino kariesas"/></coding></code>
</Condition>
XML;
        $client = $this->createMock(EspbiClient::class);
        $client->method('get')->willReturnCallback(function (string $path) use ($composition, $observation, $list, $condition): EspbiResponse {
            return match (true) {
                str_contains($path, '$document') => new EspbiResponse(404, '', ''),
                str_contains($path, 'Observation/5') => new EspbiResponse(200, '', $observation),
                str_contains($path, 'List/8') => new EspbiResponse(200, '', $list),
                str_contains($path, 'Condition/9') => new EspbiResponse(200, '', $condition),
                default => new EspbiResponse(200, '', $composition),
            };
        });
        $this->app->instance(PreviewSignedDocument::class, new PreviewSignedDocument($client));

        $this->assertSame('Nusiskundimai: Skauda', app(PreviewSignedDocument::class)->show($visit, 'e025'));
        $this->assertStringContainsString('TLK-10-AM: K02.1 Dentino kariesas', app(PreviewSignedDocument::class)->show($visit, 'diagnosis'));
    }

    public function test_espbi_tabs_turn_green_when_created_and_signing_shows_the_unsigned_count(): void
    {
        [$admin, $visit] = $this->visit();
        $this->actingAs($admin);

        $idle = Livewire::test(EditVisit::class, ['record' => $visit->id])->html();
        $this->assertStringNotContainsString('data-espbi-done', $idle);
        $this->assertStringContainsString('data-sign="true"', $idle);

        $visit->update([
            'espbi_arrived_at' => '2026-11-22 15:15:20',
            'espbi_encounter_ref' => 'Encounter/99/_history/1',
            'e025_complaint' => 'Skauda',
            'referral_espbi_id' => '321',
            'referral_signed_at' => '2026-11-22 16:00:00',
        ]);

        $pending = Livewire::test(EditVisit::class, ['record' => $visit->id])->html();

        $this->assertSame(4, substr_count($pending, 'data-espbi-done="true"'));
        $this->assertSame(2, substr_count($pending, 'data-espbi-ready="true"'));
        $this->assertStringContainsString('data-sign="pending"', $pending);
        $this->assertStringNotContainsString('data-sign="done"', $pending);
        $this->assertMatchesRegularExpression('/data-sign="pending"[\s\S]*?fi-badge-label">\s*1\s*</', $pending);

        $visit->update([
            'e025_complaint' => null,
            'e025_espbi_id' => '654',
            'e025_signed_at' => '2026-11-22 16:10:00',
        ]);

        $done = Livewire::test(EditVisit::class, ['record' => $visit->id])->html();

        $this->assertSame(6, substr_count($done, 'data-espbi-done="true"'));
        $this->assertStringContainsString('data-sign="done"', $done);
        $this->assertStringNotContainsString('data-sign="pending"', $done);
    }

    public function test_the_signing_tab_lists_unsigned_documents_from_the_patients_other_visits(): void
    {
        [$admin, $visit] = $this->visit();
        Visit::query()->create([
            'author_id' => $visit->author_id,
            'doctor_id' => $visit->doctor_id,
            'cabinet_id' => $visit->cabinet_id,
            'customer_id' => $visit->customer_id,
            'visit_type_id' => $visit->visit_type_id,
            'visit_starts' => '2026-11-16 08:00:00',
            'visit_ends' => '2026-11-16 09:00:00',
            'referral_type' => '226101',
            'referral_note' => 'Konsultacija',
        ]);
        $this->actingAs($admin);

        $modal = Livewire::test(Calendar::class)
            ->mountAction('editVisit', ['visit' => $visit->id])
            ->assertMountedActionModalSee('Kiti šio paciento vizitai')
            ->assertMountedActionModalSee('2026-11-16 08:00 · Siuntimas')
            ->assertMountedActionModalDontSee('Nėra nepasirašytų dokumentų.');

        $this->assertMatchesRegularExpression(
            '/data-sign="pending"[\s\S]*?fi-badge-label">\s*1\s*</',
            $modal->getMountedActionModalHtml(),
        );
    }

    public function test_a_visit_without_documents_has_an_empty_signing_tab(): void
    {
        [$admin, $visit] = $this->visit();
        $this->actingAs($admin);

        Livewire::test(Calendar::class)
            ->mountAction('editVisit', ['visit' => $visit->id])
            ->assertMountedActionModalSee('Pasirašymas')
            ->assertMountedActionModalSee('Nėra nepasirašytų dokumentų.')
            ->assertMountedActionModalDontSee('Pasirašyti');
    }

    private function mockReferralSigning(): void
    {
        $referral = $this->createMock(ReferralDocument::class);
        $referral->expects($this->once())
            ->method('create')
            ->with('39001010000', '1152960501', $this->anything(), '226101', 'Konsultacija dėl 36 danties', 'primary')
            ->willReturn(new EspbiResponse(201, "Location: Composition/321/_history/1\r\n", ''));
        $this->app->instance(ReferralDocument::class, $referral);
        $this->app->instance(VisitDocument::class, $this->createMock(VisitDocument::class));
        $this->app->instance(PrescriptionDocument::class, $this->createMock(PrescriptionDocument::class));

        $signer = $this->createMock(DocumentSigner::class);
        $signer->expects($this->once())->method('start')
            ->with('321', '1152960501', '', $this->anything())
            ->willReturn([
                'url' => 'https://gosign.test/sign',
                'transactionId' => '999',
            ]);
        $signer->expects($this->once())
            ->method('confirm')
            ->with('999', '1152960501')
            ->willReturn(new EspbiResponse(200, '', ''));
        $this->app->instance(DocumentSigner::class, $signer);
    }

    /**
     * @return array{0: User, 1: Visit}
     */
    private function visit(): array
    {
        $admin = User::factory()->create(['roles' => [UserRole::Admin]]);
        $doctor = User::factory()->create([
            'roles' => [UserRole::Doctor],
            'espbi_practitioner_id' => '1152960501',
        ]);
        $cabinet = User::factory()->create(['roles' => [UserRole::Room]]);
        $customer = Customer::query()->create([
            'name' => 'Asta',
            'surname' => 'Testiene',
        ]);
        $type = VisitType::query()->create(['name' => 'Atspaudas', 'color' => '#336699', 'default_time' => 30]);
        $visit = Visit::query()->create([
            'author_id' => $admin->id,
            'doctor_id' => $doctor->id,
            'cabinet_id' => $cabinet->id,
            'customer_id' => $customer->id,
            'visit_type_id' => $type->id,
            'visit_starts' => '2026-11-22 15:00:00',
            'visit_ends' => '2026-11-22 15:30:00',
        ]);

        return [$admin, $visit];
    }
}
