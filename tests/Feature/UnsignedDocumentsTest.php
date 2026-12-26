<?php

namespace Tests\Feature;

use App\Enums\ScheduleType;
use App\Enums\UserRole;
use App\Filament\Forms\EspbiPersonalCode;
use App\Filament\Pages\UnsignedDocuments;
use App\Models\Customer;
use App\Models\Log;
use App\Models\User;
use App\Models\Visit;
use App\Models\VisitType;
use App\Models\WorkSchedule;
use App\Services\Espbi\DocumentReadiness;
use App\Services\Espbi\DocumentSigner;
use App\Services\Espbi\EspbiClient;
use App\Services\Espbi\EspbiResponse;
use App\Services\Espbi\PrescriptionDocument;
use App\Services\Espbi\PreviewSignedDocument;
use App\Services\Espbi\ReferralDocument;
use App\Services\Espbi\SignVisitDocuments;
use App\Services\Espbi\VisitDocument;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Tests\TestCase;

class UnsignedDocumentsTest extends TestCase
{
    use RefreshDatabase;

    public function test_managers_see_every_unsigned_visit_and_doctors_see_only_their_own(): void
    {
        $admin = User::factory()->create(['roles' => [UserRole::Admin]]);
        $manager = User::factory()->create(['roles' => [UserRole::Manager]]);
        $doctor = User::factory()->create(['roles' => [UserRole::Doctor]]);
        $other = User::factory()->create(['roles' => [UserRole::Doctor]]);
        $registrator = User::factory()->create(['roles' => [UserRole::Registrator]]);
        $own = $this->visit($admin, $doctor, [
            'e025_complaint' => 'Skauda',
            'diagnosis_code' => 'K02.1',
        ]);
        $foreign = $this->visit($admin, $other, ['referral_note' => 'Konsultacija']);
        $signed = $this->visit($admin, $doctor, [
            'e025_signed_at' => '2026-11-22 12:00:00',
            'e025_espbi_id' => '1',
        ]);
        $empty = $this->visit($admin, $doctor, []);

        $this->actingAs($admin);
        Livewire::test(UnsignedDocuments::class)
            ->assertCountTableRecords(3)
            ->assertSee('Aprašymas')
            ->assertSee('Diagnozė')
            ->assertSee('Siuntimas')
            ->assertSee('Pasirašyti')
            ->assertSeeHtml('unsigned-sign')
            ->assertCanNotSeeTableRecords([$this->row($signed, 'e025'), $this->row($empty, 'e025')]);
        $this->assertSame('3', UnsignedDocuments::getNavigationBadge());

        $this->actingAs($manager);
        $this->assertSame('3', UnsignedDocuments::getNavigationBadge());

        $this->actingAs($doctor);
        Livewire::test(UnsignedDocuments::class)
            ->assertCountTableRecords(2)
            ->assertCanSeeTableRecords([$this->row($own, 'e025'), $this->row($own, 'diagnosis')])
            ->assertCanNotSeeTableRecords([$this->row($foreign, 'referral')]);
        $this->assertSame('2', UnsignedDocuments::getNavigationBadge());

        $this->actingAs($registrator);
        $this->assertFalse(UnsignedDocuments::canAccess());
    }

    public function test_date_columns_are_never_compared_with_an_empty_string(): void
    {
        $sql = \App\Support\UnsignedDocuments::query()->toRawSql();

        $this->assertStringContainsString('"diagnosis_code" != \'\'', str_replace('`', '"', $sql));
        $this->assertStringNotContainsString('"diagnosis_date" != \'\'', str_replace('`', '"', $sql));

        $admin = User::factory()->create(['roles' => [UserRole::Admin]]);
        $doctor = User::factory()->create(['roles' => [UserRole::Doctor]]);
        $this->visit($admin, $doctor, ['diagnosis_code' => 'K02.1', 'diagnosis_date' => '2026-12-01']);

        $this->actingAs($admin);

        $this->assertSame('1', UnsignedDocuments::getNavigationBadge());
    }

    public function test_a_room_sees_doctors_working_today_or_on_the_previous_work_day(): void
    {
        Carbon::setTestNow('2026-11-23 10:00:00');
        $admin = User::factory()->create(['roles' => [UserRole::Admin]]);
        $room = User::factory()->create(['roles' => [UserRole::Room]]);
        $friday = User::factory()->create(['roles' => [UserRole::Doctor]]);
        $thursday = User::factory()->create(['roles' => [UserRole::Doctor]]);
        $today = User::factory()->create(['roles' => [UserRole::Doctor]]);
        $this->shift($friday, '2026-11-20 08:00:00');
        $this->shift($thursday, '2026-11-19 08:00:00');
        $this->shift($today, '2026-11-23 08:00:00');
        $fridayVisit = $this->visit($admin, $friday, ['e025_treatment' => 'Plomba']);
        $thursdayVisit = $this->visit($admin, $thursday, ['e025_treatment' => 'Higiena']);
        $todayVisit = $this->visit($admin, $today, ['prescription_name' => 'Ibuprofenas']);

        $this->actingAs($room);
        Livewire::test(UnsignedDocuments::class)
            ->assertCountTableRecords(2)
            ->assertCanSeeTableRecords([$this->row($fridayVisit, 'e025'), $this->row($todayVisit, 'prescription')])
            ->assertCanNotSeeTableRecords([$this->row($thursdayVisit, 'e025')]);

        Carbon::setTestNow('2026-11-24 10:00:00');
        $monday = User::factory()->create(['roles' => [UserRole::Doctor]]);
        $this->shift($monday, '2026-11-23 08:00:00');
        $mondayVisit = $this->visit($admin, $monday, ['e025_anamnesis' => 'Vakar']);

        Livewire::test(UnsignedDocuments::class)
            ->assertCountTableRecords(2)
            ->assertCanSeeTableRecords([$this->row($todayVisit, 'prescription'), $this->row($mondayVisit, 'e025')])
            ->assertCanNotSeeTableRecords([$this->row($fridayVisit, 'e025'), $this->row($thursdayVisit, 'e025')]);

        Carbon::setTestNow();
    }

    public function test_each_document_has_its_own_sign_button(): void
    {
        $admin = User::factory()->create(['roles' => [UserRole::Admin]]);
        $doctor = User::factory()->create(['roles' => [UserRole::Doctor]]);
        $visit = $this->visit($admin, $doctor, [
            'e025_complaint' => 'Skauda',
            'diagnosis_code' => 'K02.1',
            'referral_note' => 'Konsultacija',
        ]);

        $this->mock(SignVisitDocuments::class, function ($mock) use ($visit): void {
            $mock->shouldReceive('begin')
                ->once()
                ->withArgs(function (Visit $record, array $keys, array $pending, string $personalCode) use ($visit): bool {
                    return $record->is($visit) && $keys === ['referral'] && $pending === [] && $personalCode === '10000000001';
                })
                ->andReturn('https://gosign.test/one');
        });

        $this->actingAs($admin);

        Livewire::test(UnsignedDocuments::class)
            ->assertCountTableRecords(3)
            ->callTableAction('sign', $this->row($visit, 'referral'), [
                'espbi_personal_code_sign' => '10000000001',
            ])
            ->assertRedirect('https://gosign.test/one');

        $this->assertSame([], EspbiPersonalCode::customerCodes());
    }

    public function test_a_document_can_be_edited_in_a_modal_before_signing(): void
    {
        $admin = User::factory()->create(['roles' => [UserRole::Admin]]);
        $doctor = User::factory()->create(['roles' => [UserRole::Doctor]]);
        $visit = $this->visit($admin, $doctor, [
            'e025_complaint' => 'Skauda',
            'referral_type' => '226101',
            'referral_note' => 'Konsultacija',
        ]);

        $this->actingAs($admin);

        Livewire::test(UnsignedDocuments::class)
            ->assertSee('Redaguoti')
            ->mountTableAction('edit', $this->row($visit, 'referral'))
            ->assertMountedActionModalSee('Redaguoti: Siuntimas')
            ->assertMountedActionModalSee('Siuntimas (E027)')
            ->fillForm(['referral_note' => 'Atnaujinta konsultacija'])
            ->callMountedTableAction()
            ->assertNotified('Dokumentas išsaugotas');

        $visit->refresh();
        $this->assertSame('Atnaujinta konsultacija', $visit->referral_note);
        $this->assertSame('226101', $visit->referral_type);
        $this->assertSame('Skauda', $visit->e025_complaint);
    }

    public function test_the_sign_window_stays_open_until_the_personal_code_is_filled(): void
    {
        $admin = User::factory()->create(['roles' => [UserRole::Admin]]);
        $doctor = User::factory()->create(['roles' => [UserRole::Doctor]]);
        $visit = $this->visit($admin, $doctor, ['referral_note' => 'Konsultacija']);

        $this->mock(SignVisitDocuments::class, function ($mock): void {
            $mock->shouldNotReceive('begin');
        });

        $this->actingAs($admin);

        Livewire::test(UnsignedDocuments::class)
            ->mountTableAction('sign', $this->row($visit, 'referral'))
            ->assertMountedActionModalSee('Paciento asmens kodas');
    }

    public function test_a_document_can_be_cancelled_without_sending_it(): void
    {
        $admin = User::factory()->create(['roles' => [UserRole::Admin]]);
        $doctor = User::factory()->create(['roles' => [UserRole::Doctor]]);
        $visit = $this->visit($admin, $doctor, [
            'e025_complaint' => 'Skauda',
            'diagnosis_code' => 'K02.1',
            'referral_note' => 'Konsultacija',
        ]);
        $other = $this->visit($admin, $doctor, ['referral_note' => 'Kitas']);

        $this->actingAs($admin);

        Livewire::test(UnsignedDocuments::class)
            ->assertSee('Atšaukti')
            ->assertDontSee('Kabinetas')
            ->callTableAction('cancel', $this->row($visit, 'e025'))
            ->assertNotified('Dokumentas atšauktas');

        $visit->refresh();
        $this->assertNull($visit->e025_complaint);
        $this->assertNull($visit->diagnosis_code);
        $this->assertSame('Konsultacija', $visit->referral_note);

        Livewire::test(UnsignedDocuments::class)
            ->callTableBulkAction('cancelSelected', [
                $this->row($visit, 'referral'),
                $this->row($other, 'referral'),
            ])
            ->assertNotified('Dokumentai atšaukti');

        $visit->refresh();
        $other->refresh();
        $this->assertNull($visit->referral_note);
        $this->assertNull($other->referral_note);
    }

    public function test_a_personal_code_typed_on_one_row_fills_the_same_patients_rows(): void
    {
        $admin = User::factory()->create(['roles' => [UserRole::Admin]]);
        $doctor = User::factory()->create(['roles' => [UserRole::Doctor]]);
        $customer = Customer::query()->create(['name' => 'Asta', 'surname' => 'Testiene']);
        $other = Customer::query()->create(['name' => 'Rasa', 'surname' => 'Tylioji']);
        $own = $this->visit($admin, $doctor, [
            'customer_id' => $customer->id,
            'e025_complaint' => 'Skauda',
            'diagnosis_code' => 'K02.1',
        ]);
        $this->visit($admin, $doctor, [
            'customer_id' => $other->id,
            'referral_note' => 'Konsultacija',
        ]);

        $this->actingAs($admin);

        $page = Livewire::test(UnsignedDocuments::class)
            ->assertSee('Asmens kodas')
            ->set('personalCodes.'.$customer->id, '10000000001');

        $html = $page->html();
        $this->assertSame(2, substr_count($html, 'personalCodes.'.$customer->id));
        $this->assertSame(1, substr_count($html, 'personalCodes.'.$other->id));
        $page->assertSet('personalCodes.'.$customer->id, '10000000001');
        $page->assertSet('personalCodes.'.$other->id, null);
        $this->assertEqualsCanonicalizing([
            $own->id.'-e025',
            $own->id.'-diagnosis',
        ], $page->get('selectedTableRecords'));

        $foreign = Visit::query()->where('customer_id', $other->id)->first();
        $page->set('personalCodes.'.$other->id, '10000000002');
        $this->assertEqualsCanonicalizing([
            $own->id.'-e025',
            $own->id.'-diagnosis',
            $foreign->id.'-referral',
        ], $page->get('selectedTableRecords'));
        $this->assertSame([], EspbiPersonalCode::customerCodes());

        $this->mock(SignVisitDocuments::class, function ($mock) use ($own): void {
            $mock->shouldReceive('begin')
                ->once()
                ->withArgs(function (Visit $record, array $keys, array $pending, string $personalCode) use ($own): bool {
                    return $record->is($own) && $keys === ['e025'] && $personalCode === '10000000001';
                })
                ->andReturn('https://gosign.test/row');
        });

        $page->callTableAction('sign', $this->row($own, 'e025'))
            ->assertTableActionNotMounted('sign')
            ->assertRedirect('https://gosign.test/row');

        $this->assertSame([], EspbiPersonalCode::customerCodes());
        $this->assertArrayNotHasKey((string) $customer->id, $page->get('personalCodes'));
    }

    public function test_a_personal_code_is_cleared_when_the_page_is_opened_again(): void
    {
        $admin = User::factory()->create(['roles' => [UserRole::Admin]]);
        $doctor = User::factory()->create(['roles' => [UserRole::Doctor]]);
        $customer = Customer::query()->create(['name' => 'Asta', 'surname' => 'Testiene']);
        $this->visit($admin, $doctor, [
            'customer_id' => $customer->id,
            'referral_note' => 'Konsultacija',
        ]);
        $this->actingAs($admin);
        EspbiPersonalCode::rememberForCustomer($customer->id, '10000000001');

        Livewire::test(UnsignedDocuments::class)
            ->assertSet('personalCodes', [])
            ->assertDontSee('10000000001');

        $this->assertSame([], EspbiPersonalCode::customerCodes());
    }

    public function test_clearing_a_personal_code_removes_it_for_that_patient(): void
    {
        $admin = User::factory()->create(['roles' => [UserRole::Admin]]);
        $doctor = User::factory()->create(['roles' => [UserRole::Doctor]]);
        $customer = Customer::query()->create(['name' => 'Asta', 'surname' => 'Testiene']);
        $this->visit($admin, $doctor, [
            'customer_id' => $customer->id,
            'referral_note' => 'Konsultacija',
        ]);

        $this->actingAs($admin);

        Livewire::test(UnsignedDocuments::class)
            ->set('personalCodes.'.$customer->id, '10000000001')
            ->set('personalCodes.'.$customer->id, '')
            ->assertSet('personalCodes.'.$customer->id, '');

        $this->assertSame([], EspbiPersonalCode::customerCodes());
    }

    public function test_a_personal_code_on_the_row_is_used_once_and_then_removed(): void
    {
        $admin = User::factory()->create(['roles' => [UserRole::Admin]]);
        $doctor = User::factory()->create(['roles' => [UserRole::Doctor]]);
        $visit = $this->visit($admin, $doctor, ['referral_note' => 'Konsultacija']);

        $this->mock(SignVisitDocuments::class, function ($mock) use ($visit): void {
            $mock->shouldReceive('begin')
                ->once()
                ->withArgs(function (Visit $record, array $keys, array $pending, string $personalCode) use ($visit): bool {
                    return $record->is($visit) && $keys === ['referral'] && $personalCode === '10000000001';
                })
                ->andReturn('https://gosign.test/kept');
        });

        $this->actingAs($admin);

        Livewire::test(UnsignedDocuments::class)
            ->set('personalCodes.'.$visit->customer_id, '10000000001')
            ->callTableAction('sign', $this->row($visit, 'referral'))
            ->assertRedirect('https://gosign.test/kept')
            ->assertSet('personalCodes.'.$visit->customer_id, null);

        $this->assertSame([], EspbiPersonalCode::customerCodes());
    }

    public function test_checked_documents_of_one_patient_are_signed_together(): void
    {
        $admin = User::factory()->create(['roles' => [UserRole::Admin]]);
        $doctor = User::factory()->create(['roles' => [UserRole::Doctor]]);
        $customer = Customer::query()->create(['name' => 'Asta', 'surname' => 'Testiene']);
        $later = $this->visit($admin, $doctor, [
            'customer_id' => $customer->id,
            'referral_note' => 'Konsultacija',
            'visit_starts' => '2026-11-20 09:00:00',
            'visit_ends' => '2026-11-20 09:30:00',
        ]);
        $earlier = $this->visit($admin, $doctor, [
            'customer_id' => $customer->id,
            'e025_complaint' => 'Skauda',
            'visit_starts' => '2026-11-18 09:00:00',
            'visit_ends' => '2026-11-18 09:30:00',
        ]);

        $this->mock(SignVisitDocuments::class, function ($mock) use ($later, $earlier): void {
            $mock->shouldReceive('begin')
                ->once()
                ->withArgs(function (Visit $record, array $keys, array $pending, string $personalCode) use ($later, $earlier): bool {
                    return $record->is($later)
                        && $keys === ['referral']
                        && $personalCode === '10000000001'
                        && $pending === [[
                            'visit_id' => $earlier->id,
                            'documents' => ['e025'],
                        ]];
                })
                ->andReturn('https://gosign.test/bulk');
        });

        $this->actingAs($admin);

        Livewire::test(UnsignedDocuments::class)
            ->callTableBulkAction('signSelected', [
                $this->row($later, 'referral'),
                $this->row($earlier, 'e025'),
            ], [
                'espbi_personal_code_sign' => '10000000001',
            ])
            ->assertRedirect('https://gosign.test/bulk');
    }

    public function test_checked_documents_of_different_patients_are_not_signed(): void
    {
        $admin = User::factory()->create(['roles' => [UserRole::Admin]]);
        $doctor = User::factory()->create(['roles' => [UserRole::Doctor]]);
        $first = $this->visit($admin, $doctor, ['e025_complaint' => 'Skauda']);
        $second = $this->visit($admin, $doctor, ['referral_note' => 'Konsultacija']);

        $this->mock(SignVisitDocuments::class, function ($mock): void {
            $mock->shouldNotReceive('begin');
        });

        $this->actingAs($admin);

        Livewire::test(UnsignedDocuments::class)
            ->callTableBulkAction('signSelected', [
                $this->row($first, 'e025'),
                $this->row($second, 'referral'),
            ], [
                'espbi_personal_code_sign' => '10000000001',
            ])
            ->assertNotified('Vienu kartu galima pasirašyti tik vieno paciento dokumentus.')
            ->assertNoRedirect();
    }

    public function test_the_list_can_be_filtered_by_patient_doctor_and_document(): void
    {
        $admin = User::factory()->create(['roles' => [UserRole::Admin]]);
        $doctor = User::factory()->create(['name' => 'Rūta', 'surname' => 'Gydytoja', 'roles' => [UserRole::Doctor]]);
        $other = User::factory()->create(['name' => 'Mantas', 'surname' => 'Kitas', 'roles' => [UserRole::Doctor]]);
        $patient = Customer::query()->create(['name' => 'Asta', 'surname' => 'Testiene']);
        $otherPatient = Customer::query()->create(['name' => 'Rasa', 'surname' => 'Tylioji']);
        $own = $this->visit($admin, $doctor, [
            'customer_id' => $patient->id,
            'e025_complaint' => 'Skauda',
            'diagnosis_code' => 'K02.1',
        ]);
        $foreign = $this->visit($admin, $other, [
            'customer_id' => $otherPatient->id,
            'referral_note' => 'Konsultacija',
        ]);

        $this->actingAs($admin);

        Livewire::test(UnsignedDocuments::class)
            ->assertCountTableRecords(3)
            ->filterTable('customer_id', ['value' => $patient->id])
            ->assertCountTableRecords(2)
            ->assertCanSeeTableRecords([$this->row($own, 'e025'), $this->row($own, 'diagnosis')])
            ->assertCanNotSeeTableRecords([$this->row($foreign, 'referral')])
            ->resetTableFilters()
            ->filterTable('doctor_id', ['value' => [$other->id]])
            ->assertCountTableRecords(1)
            ->assertCanSeeTableRecords([$this->row($foreign, 'referral')])
            ->resetTableFilters()
            ->filterTable('document', ['e025'])
            ->assertCountTableRecords(1)
            ->assertCanSeeTableRecords([$this->row($own, 'e025')])
            ->assertCanNotSeeTableRecords([$this->row($own, 'diagnosis'), $this->row($foreign, 'referral')]);

        $this->actingAs($doctor);
        Livewire::test(UnsignedDocuments::class)
            ->assertTableFilterHidden('doctor_id')
            ->assertTableFilterVisible('customer_id')
            ->assertTableFilterVisible('document');
    }

    public function test_the_next_visit_starts_after_the_current_one_is_signed(): void
    {
        $admin = User::factory()->create(['roles' => [UserRole::Admin]]);
        $doctor = User::factory()->create([
            'roles' => [UserRole::Doctor],
            'espbi_practitioner_id' => '1152960501',
        ]);
        $customer = Customer::query()->create(['name' => 'Asta', 'surname' => 'Testiene']);
        $first = $this->visit($admin, $doctor, [
            'customer_id' => $customer->id,
            'referral_type' => '226101',
            'referral_note' => 'Pirmas',
        ]);
        $second = $this->visit($admin, $doctor, [
            'customer_id' => $customer->id,
            'referral_type' => '226101',
            'referral_note' => 'Antras',
        ]);

        $ids = ['321', '322'];
        $referral = $this->createMock(ReferralDocument::class);
        $referral->expects($this->exactly(2))->method('create')->willReturnCallback(function () use (&$ids): EspbiResponse {
            $id = array_shift($ids);

            return new EspbiResponse(201, "Location: Composition/{$id}/_history/1\r\n", '');
        });
        $this->app->instance(ReferralDocument::class, $referral);
        $this->app->instance(VisitDocument::class, $this->createMock(VisitDocument::class));
        $this->app->instance(PrescriptionDocument::class, $this->createMock(PrescriptionDocument::class));

        $signer = $this->createMock(DocumentSigner::class);
        $signer->expects($this->exactly(2))->method('start')->willReturnCallback(function (string $id): array {
            return ['url' => 'https://gosign.test/'.$id, 'transactionId' => 't'.$id];
        });
        $signer->expects($this->once())->method('confirm')->willReturn(new EspbiResponse(200, '', ''));
        $this->app->instance(DocumentSigner::class, $signer);

        $this->actingAs($admin);

        $url = app(SignVisitDocuments::class)->begin($first, ['referral'], [[
            'visit_id' => $second->id,
            'documents' => ['referral'],
        ]], '10000000001');

        $this->assertSame('https://gosign.test/321', $url);

        $this->get(route('espbi.sign.return', $first))
            ->assertRedirect('https://gosign.test/322');
    }

    public function test_the_sign_icon_is_red_until_required_fields_are_filled(): void
    {
        $admin = User::factory()->create(['roles' => [UserRole::Admin]]);
        $doctor = User::factory()->create(['roles' => [UserRole::Doctor]]);
        $visit = $this->visit($admin, $doctor, [
            'e025_complaint' => 'Skauda',
            'e025_anamnesis' => 'Anamnezė',
            'e025_objective' => 'Būsena',
            'e025_treatment' => 'Gydymas',
            'e025_recommendations' => 'Rekomendacijos',
            'diagnosis_code' => 'K02.1',
            'diagnosis_status' => '55561003',
            'diagnosis_verification' => 'confirmed',
        ]);

        $this->actingAs($admin);

        $this->assertSame('Trūksta: diagnozės tipo.', DocumentReadiness::hint($visit, 'e025'));

        Livewire::test(UnsignedDocuments::class)
            ->assertSeeHtml('unsigned-sign-missing')
            ->assertDontSeeHtml('unsigned-sign-ready')
            ->assertSeeHtml('Tr\u016bksta: diagnoz\u0117s tipo.');

        $visit->update(['diagnosis_type' => 'primary']);

        Livewire::test(UnsignedDocuments::class)
            ->assertSeeHtml('unsigned-sign-ready')
            ->assertDontSeeHtml('unsigned-sign-missing');

        $ready = new Visit([
            'e025_complaint' => 'Skauda',
            'e025_anamnesis' => 'Anamnezė',
            'e025_objective' => 'Būsena',
            'e025_treatment' => 'Gydymas',
            'e025_recommendations' => 'Rekomendacijos',
            'diagnosis_code' => 'K02.1',
            'diagnosis_type' => 'primary',
            'diagnosis_status' => '55561003',
        ]);
        $this->assertTrue(DocumentReadiness::ready($ready, 'e025'));
        $this->assertTrue(DocumentReadiness::ready($ready, 'diagnosis'));

        $ready->diagnosis_type = null;
        $this->assertFalse(DocumentReadiness::ready($ready, 'diagnosis'));

        $ready->diagnosis_type = 'primary';
        $ready->diagnosis_status = '413322009';
        $this->assertFalse(DocumentReadiness::ready($ready, 'e025'));
        $ready->diagnosis_circumstances = 'Pasveiko';
        $this->assertTrue(DocumentReadiness::ready($ready, 'e025'));

        $referral = new Visit([
            'referral_type' => '226101',
            'referral_note' => 'Konsultacija',
            'referral_complaint' => 'Skauda',
            'referral_anamnesis' => 'Anamnezė',
            'referral_objective' => 'Būsena',
            'referral_treatment' => 'Gydymas',
        ]);
        $this->assertTrue(DocumentReadiness::ready($referral, 'referral'));
        $referral->referral_note = null;
        $this->assertFalse(DocumentReadiness::ready($referral, 'referral'));

        $prescription = new Visit([
            'prescription_type' => 'kp',
            'prescription_name' => 'Skalavimas',
            'prescription_dosage' => 'Du kartus',
            'diagnosis_code' => 'K02.1',
        ]);
        $this->assertTrue(DocumentReadiness::ready($prescription, 'prescription'));
        $this->assertNull(DocumentReadiness::hint($prescription, 'prescription'));
        $prescription->diagnosis_code = null;
        $this->assertSame('Trūksta: TLK kodo.', DocumentReadiness::hint($prescription, 'prescription'));
        $prescription->diagnosis_code = 'K02.1';
        $prescription->prescription_type = 'va';
        $this->assertSame('Trūksta: vaistų registro produkto.', DocumentReadiness::hint($prescription, 'prescription'));
    }

    public function test_a_prescription_reads_the_tlk_code_from_the_signed_diagnosis(): void
    {
        $admin = User::factory()->create(['roles' => [UserRole::Admin]]);
        $doctor = User::factory()->create([
            'roles' => [UserRole::Doctor],
            'espbi_practitioner_id' => '1152960501',
        ]);
        $visit = $this->visit($admin, $doctor, [
            'diagnosis_espbi_id' => '654',
            'diagnosis_signed_at' => '2026-11-23 10:16:49',
            'prescription_type' => 'ev',
            'prescription_name' => 'Skalavimas',
            'prescription_dosage' => 'Du kartus',
        ]);
        $this->actingAs($admin);

        $composition = <<<'XML'
<Composition xmlns="http://hl7.org/fhir">
    <section><content><reference value="Condition/77"/></content></section>
</Composition>
XML;
        $condition = <<<'XML'
<Condition xmlns="http://hl7.org/fhir">
    <code><coding><system value="http://esveikata.lt/classifiers/TLK-10-AM"/><code value="K02.1"/><display value="Dentino kariesas"/></coding></code>
</Condition>
XML;
        $client = $this->createMock(EspbiClient::class);
        $client->expects($this->exactly(2))
            ->method('get')
            ->willReturnCallback(function (string $path) use ($composition, $condition): EspbiResponse {
                return match ($path) {
                    '/Composition/654/$document' => new EspbiResponse(200, '', $composition),
                    'Condition/77' => new EspbiResponse(200, '', $condition),
                    default => new EspbiResponse(404, '', ''),
                };
            });
        $this->app->instance(PreviewSignedDocument::class, new PreviewSignedDocument($client));

        $this->assertNull(DocumentReadiness::hint($visit, 'prescription'));
        $this->assertNull($visit->refresh()->diagnosis_code);

        $prescription = $this->createMock(PrescriptionDocument::class);
        $prescription->expects($this->once())
            ->method('create')
            ->with('39001010000', '1152960501', 'ev', 'K02.1', $this->callback(fn (array $product): bool => $product['name'] === 'Skalavimas'))
            ->willReturn(new EspbiResponse(201, "Location: Composition/900/_history/1\r\n", ''));
        $this->app->instance(PrescriptionDocument::class, $prescription);
        $this->app->instance(VisitDocument::class, $this->createMock(VisitDocument::class));
        $this->app->instance(ReferralDocument::class, $this->createMock(ReferralDocument::class));
        $signer = $this->createMock(DocumentSigner::class);
        $signer->expects($this->once())->method('start')->willReturn([
            'url' => 'https://gosign.test/sign',
            'transactionId' => '999',
        ]);
        $this->app->instance(DocumentSigner::class, $signer);

        $url = app(SignVisitDocuments::class)->begin($visit, ['prescription'], [], '39001010000');

        $this->assertSame('https://gosign.test/sign', $url);
        $this->assertNull($visit->refresh()->diagnosis_code);

        $log = Log::query()->where('action', Log::ACTION_ESVEIKATA_DOCUMENT_GET)->first();
        $this->assertNotNull($log);
        $this->assertTrue($log->success);
        $this->assertSame('diagnosis', $log->context['document']);
        $this->assertSame('654', $log->context['espbi_id']);
        $this->assertStringNotContainsString('K02.1', (string) json_encode($log->context));
    }

    /**
     * @param  array<string, mixed>  $extra
     */
    private function visit(User $author, User $doctor, array $extra): Visit
    {
        $cabinet = User::factory()->create(['roles' => [UserRole::Room]]);
        $customer = Customer::query()->create(['name' => 'Asta', 'surname' => 'Testiene']);
        $type = VisitType::query()->first() ?? VisitType::query()->create([
            'name' => 'Gydymas',
            'color' => '#336699',
            'default_time' => 30,
        ]);

        return Visit::query()->create([
            'author_id' => $author->id,
            'cabinet_id' => $cabinet->id,
            'doctor_id' => $doctor->id,
            'customer_id' => $customer->id,
            'visit_type_id' => $type->id,
            'visit_starts' => '2026-11-18 09:00:00',
            'visit_ends' => '2026-11-18 09:30:00',
            ...$extra,
        ]);
    }

    private function row(Visit $visit, string $document): Visit
    {
        $copy = $visit->replicate();
        $copy->id = $visit->id;
        $copy->exists = true;
        $copy->setAttribute('document', $document);

        return $copy;
    }

    private function shift(User $doctor, string $start): void
    {
        $from = Carbon::parse($start);
        $schedule = new WorkSchedule([
            'user_id' => $doctor->id,
            'type' => ScheduleType::Work,
        ]);
        $schedule->place($from, $from->copy()->addHours(8));
        $schedule->save();
    }
}
