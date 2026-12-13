<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Filament\Pages\Calendar;
use App\Filament\Resources\Prescriptions\PrescriptionResource;
use App\Models\Customer;
use App\Models\Prescription;
use App\Models\User;
use App\Models\Visit;
use App\Models\VisitType;
use App\Services\Espbi\ClinicalContext;
use App\Services\Espbi\ContextFactory;
use App\Services\Espbi\DocumentReadiness;
use App\Services\Espbi\EspbiCatalog;
use App\Services\Espbi\EspbiClient;
use App\Services\Espbi\EspbiResponse;
use App\Services\Espbi\PrescriptionDocument;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class PrescriptionMedicineTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_registered_medicine_is_stored_from_the_local_catalog(): void
    {
        [$admin, $visit] = $this->visit();
        $this->actingAs($admin);
        Prescription::query()->create(['external_id' => '100', 'name' => 'Ibuprofenas']);
        $this->assertSame('Vaistų registras', PrescriptionResource::getNavigationLabel());

        Livewire::test(Calendar::class)
            ->mountAction('editVisit', ['visit' => $visit->id])
            ->set('mountedActions.0.data.prescription_type', 'va')
            ->set('mountedActions.0.data.prescription_product_id', '100')
            ->set('mountedActions.0.data.prescription_dosage', 'Du kartus')
            ->set('mountedActions.0.data.prescription_substance', 'Sena medžiaga')
            ->callMountedAction();

        $visit->refresh();
        $this->assertSame('va', $visit->prescription_type);
        $this->assertSame('100', $visit->prescription_product_id);
        $this->assertSame('Ibuprofenas', $visit->prescription_name);
        $this->assertNull($visit->prescription_substance);
        $this->assertNull(DocumentReadiness::hint($visit, 'prescription'));

        $visit->update([
            'prescription_type' => 'kp',
            'prescription_product_id' => '100',
            'prescription_name' => 'Skalavimas',
            'prescription_dosage' => 'Du kartus',
        ]);
        $this->assertNull($visit->prescription_product_id);
        $this->assertSame('Skalavimas', $visit->prescription_name);
    }

    public function test_a_medicine_without_a_catalog_row_cannot_be_signed(): void
    {
        $visit = new Visit([
            'prescription_type' => 'va',
            'prescription_product_id' => '100',
            'prescription_name' => 'Ibuprofenas',
            'prescription_dosage' => 'Du kartus',
            'diagnosis_code' => 'K02.1',
        ]);

        $this->assertSame('Trūksta: vaistų registro produkto.', DocumentReadiness::hint($visit, 'prescription'));
    }

    public function test_a_registered_medicine_points_at_the_catalog_product(): void
    {
        $context = $this->createMock(ContextFactory::class);
        $context->expects($this->once())->method('open')->willReturn($this->context());
        $client = $this->createMock(EspbiClient::class);
        $client->expects($this->once())
            ->method('get')
            ->with('/Medication/100', '1152960501')
            ->willReturn(new EspbiResponse(200, "Content-Location: Medication/100/_history/3\r\n", ''));
        $client->expects($this->once())
            ->method('post')
            ->with('', '1152960501', $this->callback(function (string $body): bool {
                return str_contains($body, '<valueCode value="va"/>')
                    && str_contains($body, '<reference value="Medication/100/_history/3"/>')
                    && ! str_contains($body, 'otherName');
            }))
            ->willReturn(new EspbiResponse(201, "Location: Composition/9/_history/1\r\n", ''));

        $created = (new PrescriptionDocument($client, $context, new EspbiCatalog))->create(
            '39001010000',
            '1152960501',
            'va',
            'K02.1',
            ['name' => 'Ibuprofenas', 'dosage' => 'Du kartus', 'medicationId' => '100'],
        );

        $this->assertSame('Composition/9/_history/1', $created->created('Composition'));
    }

    public function test_other_prescription_types_stay_free_text(): void
    {
        $context = $this->createMock(ContextFactory::class);
        $context->method('open')->willReturn($this->context());
        $client = $this->createMock(EspbiClient::class);
        $client->expects($this->never())->method('get');
        $client->expects($this->once())
            ->method('post')
            ->with('', '1152960501', $this->callback(function (string $body): bool {
                return str_contains($body, '<valueCode value="ev"/>')
                    && str_contains($body, 'otherName')
                    && str_contains($body, 'extemporaneousDescription')
                    && ! str_contains($body, 'Medication/100');
            }))
            ->willReturn(new EspbiResponse(201, "Location: Composition/9/_history/1\r\n", ''));

        (new PrescriptionDocument($client, $context, new EspbiCatalog))->create(
            '39001010000',
            '1152960501',
            'ev',
            'K02.1',
            ['name' => 'Skalavimas', 'dosage' => 'Du kartus', 'making' => 'Sumaišyti'],
        );
    }

    public function test_a_medicine_without_a_chosen_product_is_not_sent(): void
    {
        $client = $this->createMock(EspbiClient::class);
        $client->expects($this->never())->method('get');
        $client->expects($this->never())->method('post');
        $context = $this->createMock(ContextFactory::class);
        $context->expects($this->never())->method('open');

        $this->expectExceptionMessage('Pasirinkite vaistą iš registro.');

        (new PrescriptionDocument($client, $context, new EspbiCatalog))->create(
            '39001010000',
            '1152960501',
            'va',
            'K02.1',
            ['name' => 'Ibuprofenas', 'dosage' => 'Du kartus'],
        );
    }

    private function context(): ClinicalContext
    {
        return new ClinicalContext(
            '42',
            'Patient/42/_history/1',
            'Practitioner/1152960501/_history/1',
            'Organization/1/_history/1',
            '226101',
            'Odontologas',
            'Encounter/9/_history/1',
            '',
        );
    }

    /**
     * @return array{0: User, 1: Visit}
     */
    private function visit(): array
    {
        $admin = User::factory()->create(['roles' => [UserRole::Admin]]);
        $doctor = User::factory()->create(['roles' => [UserRole::Doctor]]);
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
            'visit_starts' => '2026-11-19 15:00:00',
            'visit_ends' => '2026-11-19 17:30:00',
            'diagnosis_code' => 'K02.1',
        ]);

        return [$admin, $visit];
    }
}
