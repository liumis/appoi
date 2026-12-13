<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Filament\Forms\InlineCustomer;
use App\Filament\Pages\Calendar;
use App\Filament\Resources\Customers\Pages\ListCustomers;
use App\Filament\Resources\Visits\Pages\ListVisits;
use App\Filament\Resources\Visits\VisitResource;
use App\Models\Customer;
use App\Models\User;
use App\Models\Visit;
use App\Models\VisitType;
use App\Support\PanelAccess;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class RoleAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_highest_role_wins_when_several_are_assigned(): void
    {
        $user = User::factory()->create([
            'roles' => [UserRole::Doctor, UserRole::Manager],
        ]);

        $this->assertSame(UserRole::Manager, PanelAccess::role($user));
        $this->assertTrue(PanelAccess::allows($user, 'system'));
        $this->assertFalse(PanelAccess::allows($user, 'settings'));
        $this->assertTrue(PanelAccess::seesPhones($user));
        $this->assertNull(PanelAccess::forcedDoctorId($user));
    }

    public function test_each_role_sees_only_its_part_of_the_panel(): void
    {
        $admin = $this->person(UserRole::Admin);
        $manager = $this->person(UserRole::Manager);
        $registrator = $this->person(UserRole::Registrator);
        $room = $this->person(UserRole::Room);
        $doctor = $this->person(UserRole::Doctor);

        $this->actingAs($admin)->get('/admin/settings')->assertOk();
        $this->actingAs($admin)->get('/admin/calendar')->assertOk()->assertSee('Kainynas');

        $this->actingAs($manager)->get('/admin/users')->assertOk();
        $this->actingAs($manager)->get('/admin/settings')->assertForbidden();

        $this->actingAs($registrator)->get('/admin/prices')->assertOk();
        $this->actingAs($registrator)->get('/admin/users')->assertForbidden();
        $this->actingAs($registrator)->get('/admin/settings')->assertForbidden();
        $this->actingAs($registrator)->get('/admin/visit-descriptions')->assertOk();

        $this->actingAs($room)->get('/admin/calendar')->assertOk();
        $this->actingAs($room)->get('/admin/customers')->assertOk();
        $this->actingAs($room)->get('/admin/visits')->assertOk();
        $this->actingAs($room)->get('/admin/reception')->assertForbidden();
        $this->actingAs($room)->get('/admin/prices')->assertForbidden();
        $this->actingAs($room)->get('/admin/users')->assertForbidden();

        $this->actingAs($doctor)->get('/admin/calendar')->assertOk();
        $this->actingAs($doctor)->get('/admin/visits')->assertOk();
        $this->actingAs($doctor)->get('/admin/customers')->assertForbidden();
        $this->actingAs($doctor)->get('/admin/reception')->assertForbidden();
    }

    public function test_the_prescription_catalog_is_hidden_and_templates_stay_in_the_menu(): void
    {
        $admin = $this->person(UserRole::Admin);

        $html = $this->actingAs($admin)->get('/admin/calendar')->assertOk()->getContent();
        $templates = strpos($html, '/admin/prescription-templates');
        $prices = strpos($html, 'Kainynas');
        $system = strpos($html, 'Sistema');

        $this->assertNotFalse($templates);
        $this->assertNotFalse($prices);
        $this->assertNotFalse($system);
        $this->assertGreaterThan($prices, $templates);
        $this->assertGreaterThan($prices, $system);
        $this->assertDoesNotMatchRegularExpression('#/admin/prescriptions(?:["\'/?]|$)#', $html);
    }

    public function test_a_room_starts_on_its_own_cabinet_and_does_not_see_phones(): void
    {
        $room = $this->person(UserRole::Room, '1. Kabinetas');
        $customer = Customer::query()->create([
            'name' => 'Rimas',
            'surname' => 'Slaptas',
            'phone' => '+37069991111',
            'status' => 'active',
        ]);

        $this->actingAs($room);

        Livewire::test(Calendar::class)
            ->assertSet('filters.cabinet_id', [$room->id]);

        Livewire::test(ListVisits::class)
            ->assertSet('tableFilters.cabinet_id.value', [$room->id]);

        Livewire::test(ListCustomers::class)
            ->assertSee('Slaptas')
            ->assertDontSee('+37069991111');

        $this->assertSame('Rimas Slaptas', InlineCustomer::optionLabel($customer));
    }

    public function test_a_doctor_sees_only_visits_assigned_to_them(): void
    {
        $doctor = $this->person(UserRole::Doctor, 'Agnė');
        $other = $this->person(UserRole::Doctor, 'Greta');
        $type = VisitType::query()->create(['name' => 'Apžiūra', 'default_time' => 30]);
        $ownCustomer = Customer::query()->create([
            'name' => 'Savas',
            'surname' => 'Pacientas',
            'phone' => '+37061110001',
            'status' => 'active',
        ]);
        $otherCustomer = Customer::query()->create([
            'name' => 'Svetimas',
            'surname' => 'Pacientas',
            'phone' => '+37061110002',
            'status' => 'active',
        ]);

        $own = Visit::query()->create([
            'author_id' => $doctor->id,
            'doctor_id' => $doctor->id,
            'customer_id' => $ownCustomer->id,
            'visit_type_id' => $type->id,
            'visit_starts' => now()->addDay()->setTime(9, 0),
            'visit_ends' => now()->addDay()->setTime(9, 30),
        ]);
        $foreign = Visit::query()->create([
            'author_id' => $other->id,
            'doctor_id' => $other->id,
            'customer_id' => $otherCustomer->id,
            'visit_type_id' => $type->id,
            'visit_starts' => now()->addDay()->setTime(10, 0),
            'visit_ends' => now()->addDay()->setTime(10, 30),
        ]);

        $this->actingAs($doctor);

        $this->get(VisitResource::getUrl('index'))
            ->assertOk()
            ->assertSee('Savas Pacientas')
            ->assertDontSee('Svetimas Pacientas')
            ->assertDontSee('+37061110001');

        $this->get(VisitResource::getUrl('edit', ['record' => $foreign]))
            ->assertNotFound();

        $this->get(VisitResource::getUrl('edit', ['record' => $own]))
            ->assertOk();
    }

    private function person(UserRole $role, string $name = 'Vardenis'): User
    {
        return User::factory()->create([
            'name' => $name,
            'surname' => $role->value,
            'roles' => [$role],
        ]);
    }
}
