<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Filament\Resources\PriceItems\Pages\CreatePriceItem;
use App\Filament\Resources\PriceItems\Pages\EditPriceItem;
use App\Filament\Resources\PriceItems\Pages\ListPriceItems;
use App\Filament\Resources\PriceItems\PriceItemResource;
use App\Models\PriceItem;
use App\Models\User;
use Database\Seeders\PriceItemSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class PriceItemTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_price_can_be_created_edited_and_deleted(): void
    {
        $admin = User::factory()->create(['roles' => [UserRole::Admin]]);
        $this->actingAs($admin);

        Livewire::test(CreatePriceItem::class)
            ->fillForm([
                'category' => 'Burnos higiena ir balinimas',
                'name' => 'Higiena',
                'price_from' => 40,
                'price_to' => 30,
                'default_price' => 35,
            ])
            ->call('create')
            ->assertHasFormErrors(['price_to' => 'gte']);

        Livewire::test(CreatePriceItem::class)
            ->fillForm([
                'category' => 'Burnos higiena ir balinimas',
                'name' => 'Higiena',
                'price_from' => 30,
                'price_to' => 50,
                'default_price' => 60,
            ])
            ->call('create')
            ->assertHasFormErrors(['default_price' => 'lte']);

        Livewire::test(CreatePriceItem::class)
            ->fillForm([
                'category' => 'Burnos higiena ir balinimas',
                'name' => 'Higiena',
                'price_from' => 30,
                'price_to' => 50,
                'default_price' => 40,
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $price = PriceItem::query()->where('name', 'Higiena')->first();

        $this->assertNotNull($price);
        $this->assertSame('Burnos higiena ir balinimas', $price->category);
        $this->assertSame('30.00', $price->price_from);
        $this->assertSame('50.00', $price->price_to);
        $this->assertSame('40.00', $price->default_price);
        $this->assertSame('Sistema', PriceItemResource::getNavigationGroup());

        Livewire::test(ListPriceItems::class)
            ->assertSee('Higiena')
            ->assertSee('30,00 €–50,00 €')
            ->assertSee('40,00 €');

        Livewire::test(EditPriceItem::class, ['record' => $price->getRouteKey()])
            ->fillForm([
                'category' => 'Burnos higiena ir balinimas',
                'name' => 'Burnos higiena',
                'price_from' => 35,
                'price_to' => 35,
                'default_price' => 35,
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $price->refresh();
        $this->assertSame('Burnos higiena', $price->name);
        $this->assertSame('35.00', $price->default_price);

        Livewire::test(ListPriceItems::class)
            ->callTableAction('delete', $price);

        $this->assertNull(PriceItem::query()->find($price->id));
    }

    public function test_the_published_price_list_imports_without_duplicates(): void
    {
        $this->seed(PriceItemSeeder::class);
        $this->seed(PriceItemSeeder::class);

        $expected = collect(PriceItemSeeder::catalog())->sum(fn (array $items): int => count($items));

        $this->assertSame($expected, PriceItem::query()->count());
        $this->assertSame(57, $expected);

        $filling = PriceItem::query()->where('name', 'Plombavimas kompozitu')->first();
        $this->assertSame('Dantų gydymas', $filling->category);
        $this->assertSame('78.00', $filling->price_from);
        $this->assertSame('89.00', $filling->price_to);
        $this->assertSame('78.00', $filling->default_price);

        $impression = PriceItem::query()->where('name', 'Atspaudas kapai')->orderBy('position')->get();
        $this->assertSame(
            ['Dantų protezavimas', 'Burnos higiena ir balinimas'],
            $impression->pluck('category')->all(),
        );

        $admin = User::factory()->create(['roles' => [UserRole::Admin]]);
        $this->actingAs($admin);

        Livewire::test(ListPriceItems::class)
            ->assertSee('Dukart spustelėkite, kad pakeistumėte')
            ->assertSeeInOrder([
                'Dantų gydymas',
                'Plombavimas kompozitu',
                'Burnos chirurgija',
                'Dantų protezavimas',
                'Gydytojo endodontologo paslaugos',
                'Bendrosios paslaugos',
                'Periodontologinės paslaugos',
                'Burnos higiena ir balinimas',
                'Kabinetinis balinimas (BEYOND sistema)',
            ])
            ->assertSee('78,00 €–89,00 €')
            ->assertSee('224,00 €');
    }

    public function test_a_price_cell_can_be_edited_inline(): void
    {
        $admin = User::factory()->create(['roles' => [UserRole::Admin]]);
        $price = PriceItem::query()->create([
            'category' => 'Dantų gydymas',
            'category_position' => 1,
            'name' => 'Plombavimas kompozitu',
            'price_from' => 78,
            'price_to' => 89,
            'default_price' => 78,
            'position' => 1,
        ]);

        $this->actingAs($admin);

        Livewire::test(ListPriceItems::class)
            ->call('savePriceCell', $price->id, 'name', 'Plomba')
            ->call('savePriceCell', $price->id, 'default_price', 90)
            ->call('savePriceRange', $price->id, 70, 60)
            ->assertOk();

        $price->refresh();
        $this->assertSame('Plomba', $price->name);
        $this->assertSame('78.00', $price->default_price);
        $this->assertSame('78.00', $price->price_from);
        $this->assertSame('89.00', $price->price_to);

        Livewire::test(ListPriceItems::class)
            ->call('savePriceCell', $price->id, 'default_price', 85)
            ->call('savePriceRange', $price->id, 80, 95)
            ->call('savePriceCell', $price->id, 'category', 'Burnos chirurgija')
            ->assertOk();

        $price->refresh();
        $this->assertSame('85.00', $price->default_price);
        $this->assertSame('80.00', $price->price_from);
        $this->assertSame('95.00', $price->price_to);
        $this->assertSame('Burnos chirurgija', $price->category);
        $this->assertSame(2, $price->category_position);
    }
}
