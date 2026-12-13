<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Filament\Forms\VisitServices;
use App\Filament\Pages\Calendar;
use App\Filament\Resources\Visits\Pages\CreateVisit;
use App\Filament\Resources\Visits\Pages\EditVisit;
use App\Models\Customer;
use App\Models\PriceItem;
use App\Models\User;
use App\Models\Visit;
use App\Models\VisitType;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class VisitServicesTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_visit_stores_several_services_and_keeps_a_custom_price(): void
    {
        $admin = User::factory()->create(['roles' => [UserRole::Admin]]);
        $doctor = User::factory()->create(['roles' => [UserRole::Doctor]]);
        $cabinet = User::factory()->create(['roles' => [UserRole::Room]]);
        $customer = Customer::query()->create(['name' => 'Orinta', 'surname' => 'Prelgauskienė']);
        $type = VisitType::query()->create(['name' => 'Gydymas', 'color' => '#336699', 'default_time' => 30]);
        $hygiene = PriceItem::query()->create([
            'category' => 'Burnos higiena ir balinimas',
            'name' => 'Higiena',
            'price_from' => 30,
            'price_to' => 50,
            'default_price' => 40,
        ]);
        $filling = PriceItem::query()->create([
            'category' => 'Dantų gydymas',
            'name' => 'Plomba',
            'price_from' => 60,
            'price_to' => 120,
            'default_price' => 80,
        ]);

        $this->actingAs($admin);

        $this->assertSame('40.00', VisitServices::defaultPrice($hygiene->id));

        Livewire::test(CreateVisit::class)
            ->assertDontSee('Paslaugos')
            ->assertDontSee('Pridėti paslaugą')
            ->fillForm([
                'cabinet_id' => $cabinet->id,
                'doctor_id' => $doctor->id,
                'customer_id' => $customer->id,
                'visit_type_id' => $type->id,
                'visit_starts' => '2026-11-23 09:00:00',
                'visit_ends' => '2026-11-23 09:30:00',
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $visit = Visit::query()->where('visit_starts', '2026-11-23 09:00:00')->first();

        $this->assertNotNull($visit);
        $this->assertCount(0, $visit->services);

        Livewire::test(EditVisit::class, ['record' => $visit->id])
            ->assertSee('Paslaugos')
            ->assertSee('Pridėti paslaugą')
            ->fillForm([
                'services' => [
                    ['price_item_id' => $hygiene->id, 'price' => 55],
                    ['price_item_id' => $filling->id, 'price' => 80],
                ],
                'services_comment' => '36 dantis',
            ])
            ->assertSee('Suma 135,00 €')
            ->assertSee('Rekomenduojama')
            ->assertSee('30,00–50,00 €')
            ->assertSee('60,00–120,00 €')
            ->assertSee('Komentaras')
            ->call('save')
            ->assertHasNoFormErrors();

        $visit->refresh();
        $this->assertSame('36 dantis', $visit->services_comment);
        $this->assertSame(
            [
                ['name' => 'Higiena', 'price' => '55.00'],
                ['name' => 'Plomba', 'price' => '80.00'],
            ],
            $visit->services()->orderBy('position')->get()->map(fn ($service): array => [
                'name' => $service->name,
                'price' => $service->price,
            ])->all(),
        );

        $editor = Livewire::test(EditVisit::class, ['record' => $visit->id]);
        $this->assertMatchesRegularExpression('/Paslaugos[\s\S]{0,500}fi-badge-label">\s*2\s*</', $editor->html());
        $loaded = collect($editor->get('data.services'))->values();

        $this->assertCount(2, $loaded);
        $this->assertSame('55.00', number_format((float) $loaded[0]['price'], 2, '.', ''));
        $this->assertSame($hygiene->id, (int) $loaded[0]['price_item_id']);

        $editor
            ->fillForm([
                'comment' => 'Be kainos keitimo',
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame('Be kainos keitimo', $visit->refresh()->comment);
        $this->assertCount(2, $visit->services);

        Livewire::test(EditVisit::class, ['record' => $visit->id])
            ->fillForm([
                'services' => [
                    ['price_item_id' => $filling->id, 'price' => 70],
                ],
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $left = $visit->services()->orderBy('position')->get();

        $this->assertCount(1, $left);
        $this->assertSame('Plomba', $left->first()->name);
        $this->assertSame('70.00', $left->first()->price);
        $this->assertSame('36 dantis', $visit->refresh()->services_comment);
    }

    public function test_a_calendar_visit_can_store_a_service(): void
    {
        $admin = User::factory()->create(['roles' => [UserRole::Admin]]);
        $doctor = User::factory()->create(['roles' => [UserRole::Doctor]]);
        $cabinet = User::factory()->create(['roles' => [UserRole::Room]]);
        $customer = Customer::query()->create(['name' => 'Simonas', 'surname' => 'Stankaitis']);
        $type = VisitType::query()->create(['name' => 'Plombavimas', 'color' => '#336699', 'default_time' => 30]);
        $item = PriceItem::query()->create([
            'category' => 'Bendrosios paslaugos',
            'name' => 'Konsultacija',
            'price_from' => 20,
            'price_to' => 30,
            'default_price' => 25,
        ]);

        $this->actingAs($admin);

        Livewire::test(Calendar::class)
            ->mountAction('createVisit', [
                'start' => '2026-11-19T14:00:00',
                'end' => '2026-11-19T14:30:00',
                'cabinet' => $cabinet->id,
            ])
            ->assertMountedActionModalDontSee('Paslaugos')
            ->fillForm([
                'doctor_id' => $doctor->id,
                'cabinet_id' => $cabinet->id,
                'customer_id' => $customer->id,
                'visit_type_id' => $type->id,
                'visit_starts' => '2026-11-19 14:00:00',
                'visit_ends' => '2026-11-19 14:30:00',
            ])
            ->callMountedAction()
            ->assertHasNoFormErrors();

        $visit = Visit::query()->where('comment', null)->where('visit_starts', '2026-11-19 14:00:00')->first();

        $this->assertNotNull($visit);
        $this->assertCount(0, $visit->services);

        Livewire::test(Calendar::class)
            ->mountAction('editVisit', ['visit' => $visit->id])
            ->assertMountedActionModalSee('Paslaugos')
            ->fillForm([
                'services' => [
                    ['price_item_id' => $item->id, 'price' => 25],
                ],
            ])
            ->callMountedAction()
            ->assertHasNoFormErrors();

        $this->assertSame('Konsultacija', $visit->refresh()->services->sole()->name);
        $this->assertSame('25.00', $visit->services->sole()->price);
    }
}
