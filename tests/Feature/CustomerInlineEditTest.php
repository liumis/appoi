<?php

namespace Tests\Feature;

use App\Enums\CustomerStatus;
use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Filament\Resources\Customers\CustomerResource;
use App\Filament\Resources\Customers\Pages\ListCustomers;
use App\Models\Customer;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class CustomerInlineEditTest extends TestCase
{
    use RefreshDatabase;

    public function test_patient_menu_shows_how_many_patients_there_are(): void
    {
        Customer::query()->create(['name' => 'Simonas', 'surname' => 'Stankaitis']);
        Customer::query()->create(['name' => 'Jonas', 'surname' => 'Jonaitis']);

        $this->assertSame('2', CustomerResource::getNavigationBadge());
    }

    public function test_double_click_cell_saves_customer_fields(): void
    {
        $user = User::factory()->create([
            'status' => UserStatus::Active,
            'roles' => [UserRole::Admin],
        ]);

        $customer = Customer::query()->create([
            'name' => 'Pietus',
            'surname' => 'Abakaitė',
            'phone' => '+37067043167',
            'email' => null,
            'birthdate' => '2000-01-01',
            'status' => CustomerStatus::Active,
            'accept_sms' => false,
            'accept_email' => false,
            'comment' => null,
        ]);

        $this->actingAs($user);

        Livewire::test(ListCustomers::class)
            ->call('saveCustomerCell', $customer->id, 'surname', 'Naujienė')
            ->call('saveCustomerCell', $customer->id, 'phone', '+37060000000')
            ->call('saveCustomerCell', $customer->id, 'email', 'pietus@example.test')
            ->call('saveCustomerCell', $customer->id, 'birthdate', '1999-12-31')
            ->call('saveCustomerCell', $customer->id, 'status', CustomerStatus::Archived->value)
            ->call('saveCustomerCell', $customer->id, 'accept_sms', true)
            ->call('saveCustomerCell', $customer->id, 'comment', 'Pastaba iš lentelės')
            ->assertOk();

        $customer->refresh();

        $this->assertSame('Naujienė', $customer->surname);
        $this->assertSame('+37060000000', $customer->phone);
        $this->assertSame('pietus@example.test', $customer->email);
        $this->assertSame('1999-12-31', $customer->birthdate->toDateString());
        $this->assertSame(CustomerStatus::Archived, $customer->status);
        $this->assertTrue($customer->accept_sms);
        $this->assertSame('Pastaba iš lentelės', $customer->comment);
    }

    public function test_invalid_cell_value_is_rejected(): void
    {
        $user = User::factory()->create([
            'status' => UserStatus::Active,
            'roles' => [UserRole::Admin],
        ]);

        $customer = Customer::query()->create([
            'name' => 'Pietus',
            'status' => CustomerStatus::Active,
        ]);

        $this->actingAs($user);

        Livewire::test(ListCustomers::class)
            ->call('saveCustomerCell', $customer->id, 'name', '')
            ->call('saveCustomerCell', $customer->id, 'email', 'ne-el-pastas')
            ->call('saveCustomerCell', $customer->id, 'password', 'secret')
            ->assertOk();

        $customer->refresh();

        $this->assertSame('Pietus', $customer->name);
        $this->assertNull($customer->email);
    }
}
