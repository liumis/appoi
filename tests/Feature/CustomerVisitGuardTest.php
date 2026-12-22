<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Filament\Resources\Customers\Pages\ListCustomers;
use App\Models\Customer;
use App\Models\User;
use App\Models\Visit;
use App\Models\VisitType;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Livewire\Livewire;
use Tests\TestCase;

class CustomerVisitGuardTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_customer_with_visits_cannot_be_deleted(): void
    {
        $admin = User::factory()->create(['roles' => [UserRole::Admin]]);
        $doctor = User::factory()->create(['roles' => [UserRole::Doctor]]);
        $customer = Customer::query()->create(['name' => 'Linas', 'surname' => 'Šimulis']);
        $type = VisitType::query()->create(['name' => 'Plombavimas', 'color' => '#bd2f97', 'default_time' => 30]);

        Visit::query()->create([
            'author_id' => $admin->id,
            'doctor_id' => $doctor->id,
            'cabinet_id' => $doctor->id,
            'customer_id' => $customer->id,
            'visit_type_id' => $type->id,
            'visit_starts' => '2027-01-26 16:00:00',
            'visit_ends' => '2027-01-26 17:00:00',
        ]);

        $this->actingAs($admin);

        $this->assertTrue($customer->hasVisitHistory());
        $this->assertTrue($customer->hasActiveVisits());
        $this->assertFalse($customer->delete());
        $this->assertNull($customer->fresh()?->deleted_at);

        Livewire::test(ListCustomers::class)
            ->assertTableActionVisible('delete', $customer)
            ->callTableAction('delete', $customer)
            ->assertNotified('Paciento negalima ištrinti, nes jis turi vizitų.');

        $this->assertNull($customer->fresh()?->deleted_at);
    }

    public function test_a_customer_with_only_deleted_visits_can_be_deleted(): void
    {
        $admin = User::factory()->create(['roles' => [UserRole::Admin]]);
        $doctor = User::factory()->create(['roles' => [UserRole::Doctor]]);
        $customer = Customer::query()->create(['name' => 'Tik', 'surname' => 'Ištrinti']);
        $type = VisitType::query()->create(['name' => 'Plombavimas', 'color' => '#bd2f97', 'default_time' => 30]);
        $visit = Visit::query()->create([
            'author_id' => $admin->id,
            'doctor_id' => $doctor->id,
            'cabinet_id' => $doctor->id,
            'customer_id' => $customer->id,
            'visit_type_id' => $type->id,
            'visit_starts' => '2027-01-26 16:00:00',
            'visit_ends' => '2027-01-26 17:00:00',
        ]);
        $visit->delete();

        $this->actingAs($admin);

        $this->assertTrue($customer->hasVisitHistory());
        $this->assertFalse($customer->hasActiveVisits());
        $this->assertTrue($customer->delete());
        $this->assertNotNull(Customer::withTrashed()->find($customer->id)?->deleted_at);
    }

    public function test_a_customer_without_visits_can_be_deleted(): void
    {
        $admin = User::factory()->create(['roles' => [UserRole::Admin]]);
        $customer = Customer::query()->create(['name' => 'Be', 'surname' => 'Vizitų']);

        $this->actingAs($admin);

        $this->assertFalse($customer->hasVisitHistory());
        $this->assertFalse($customer->hasActiveVisits());
        $this->assertTrue($customer->delete());
        $this->assertNotNull(Customer::withTrashed()->find($customer->id)?->deleted_at);
    }

    public function test_restore_with_visits_brings_back_deleted_patients_who_have_visits(): void
    {
        $admin = User::factory()->create(['roles' => [UserRole::Admin]]);
        $doctor = User::factory()->create(['roles' => [UserRole::Doctor]]);
        $withVisit = Customer::query()->create(['name' => 'Linas', 'surname' => 'Šimulis']);
        $withoutVisit = Customer::query()->create(['name' => 'Be', 'surname' => 'Vizitų']);
        $type = VisitType::query()->create(['name' => 'Plombavimas', 'color' => '#bd2f97', 'default_time' => 30]);

        Visit::query()->create([
            'author_id' => $admin->id,
            'doctor_id' => $doctor->id,
            'cabinet_id' => $doctor->id,
            'customer_id' => $withVisit->id,
            'visit_type_id' => $type->id,
            'visit_starts' => '2026-11-30 16:00:00',
            'visit_ends' => '2026-11-30 17:00:00',
        ]);

        Customer::query()->whereKey($withVisit->id)->update(['deleted_at' => now()]);
        $withoutVisit->delete();

        $this->assertNull(Customer::query()->find($withVisit->id));
        $this->assertNull(Customer::query()->find($withoutVisit->id));

        Artisan::call('customers:restore-with-visits');

        $this->assertNotNull(Customer::query()->find($withVisit->id));
        $this->assertNull(Customer::query()->find($withoutVisit->id));
        $this->assertNotNull(Customer::withTrashed()->find($withoutVisit->id)?->deleted_at);
    }

    public function test_admin_can_list_and_restore_deleted_customers(): void
    {
        $admin = User::factory()->create(['roles' => [UserRole::Admin]]);
        $manager = User::factory()->create(['roles' => [UserRole::Manager]]);
        $deleted = Customer::query()->create(['name' => 'Linas', 'surname' => 'Šimulis']);
        $deleted->delete();

        $this->actingAs($admin);

        Livewire::test(ListCustomers::class)
            ->assertCanNotSeeTableRecords([$deleted])
            ->assertSee('Rodyti ištrintus')
            ->filterTable('trashed', true)
            ->assertCanSeeTableRecords([$deleted])
            ->assertTableActionVisible('restore', $deleted)
            ->assertTableActionHidden('delete', $deleted)
            ->assertTableActionHidden('edit', $deleted)
            ->callTableAction('restore', $deleted)
            ->assertTableActionHidden('restore', $deleted);

        $this->assertNull($deleted->fresh()?->deleted_at);

        Livewire::test(ListCustomers::class)
            ->assertCanSeeTableRecords([$deleted->fresh()]);

        $again = Customer::query()->create(['name' => 'Ona', 'surname' => 'Ištrinta']);
        $again->delete();

        $this->actingAs($manager);

        Livewire::test(ListCustomers::class)
            ->assertDontSee('Rodyti ištrintus')
            ->assertCanNotSeeTableRecords([$again]);
    }
}
