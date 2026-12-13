<?php

namespace Tests\Feature;

use App\Enums\CustomerStatus;
use App\Enums\UserRole;
use App\Filament\Pages\Calendar;
use App\Filament\Resources\Visits\VisitResource;
use App\Models\Customer;
use App\Models\User;
use Filament\Forms\Components\Select;
use Filament\Schemas\Components\Component;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class InlineCustomerTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_patient_can_be_created_inside_the_visit_form(): void
    {
        $admin = User::factory()->create(['roles' => [UserRole::Admin]]);
        $this->actingAs($admin);

        $component = Livewire::test(Calendar::class)
            ->mountAction('createVisit')
            ->fillForm([
                'creating_customer' => true,
                'new_customer' => [
                    'name' => 'Liudas',
                    'surname' => 'Markevičius',
                    'phone' => '+37061673010',
                    'email' => 'liudas@example.test',
                    'birthdate' => '1990-01-02',
                    'accept_sms' => true,
                    'comment' => 'Skambinti po pietų',
                ],
            ])
            ->callFormComponentAction('newCustomerActions', 'saveNewCustomer', [], [], 'mountedActionSchema0');

        $customer = Customer::query()->where('phone', '+37061673010')->first();

        $this->assertNotNull($customer);
        $this->assertSame('Liudas', $customer->name);
        $this->assertSame('Markevičius', $customer->surname);
        $this->assertSame('liudas@example.test', $customer->email);
        $this->assertSame('1990-01-02', $customer->birthdate->toDateString());
        $this->assertTrue($customer->accept_sms);
        $this->assertSame('Skambinti po pietų', $customer->comment);
        $this->assertSame(CustomerStatus::Active, $customer->status);

        $component
            ->assertSchemaStateSet([
                'customer_id' => $customer->id,
                'creating_customer' => false,
            ]);
    }

    public function test_selected_patient_links_to_all_of_their_visits(): void
    {
        $admin = User::factory()->create(['roles' => [UserRole::Admin]]);
        $customer = Customer::query()->create(['name' => 'Jonas', 'surname' => 'Jonaitis']);
        $this->actingAs($admin);

        $url = VisitResource::getUrl('index', [
            'filters' => [
                'customer_id' => ['value' => $customer->id],
                'visit_date' => ['scope' => 'future'],
            ],
        ]);

        $component = Livewire::test(Calendar::class)
            ->mountAction('createVisit');

        $component->fillForm(['customer_id' => $customer->id]);
        Component::enableVisibilityCache();

        $actions = $component->instance()->getSchema('mountedActionSchema0')->getComponent('customerVisitsLink', withHidden: true);
        $action = collect($actions?->getChildSchema()->getComponents(withHidden: true) ?? [])
            ->first(fn ($child): bool => $child->getName() === 'customerVisits');

        $this->assertNotNull($action);
        $this->assertFalse($action->isHidden());
        $this->assertSame($url, $action->getUrl());
        $this->assertStringContainsString('scope', $action->getUrl());
    }

    public function test_archived_patients_stay_hidden_until_the_checkbox_is_checked(): void
    {
        $admin = User::factory()->create(['roles' => [UserRole::Admin]]);
        $active = Customer::query()->create([
            'name' => 'Jonas',
            'surname' => 'Aktyvus',
            'status' => CustomerStatus::Active,
        ]);
        $archived = Customer::query()->create([
            'name' => 'Jonas',
            'surname' => 'Archyvas',
            'status' => CustomerStatus::Archived,
        ]);
        $otherArchived = Customer::query()->create([
            'name' => 'Petras',
            'surname' => 'Archyvas',
            'status' => CustomerStatus::Archived,
        ]);
        $this->actingAs($admin);

        $component = Livewire::test(Calendar::class)
            ->mountAction('createVisit');

        $hidden = $this->patientOptions($component->instance(), 'Jonas');

        $this->assertArrayHasKey($active->id, $hidden);
        $this->assertArrayNotHasKey($archived->id, $hidden);

        $component->fillForm([
            'show_archived_customers' => true,
            'customer_id' => $archived->id,
        ]);

        $shown = $this->patientOptions($component->instance(), 'Jonas');
        $others = $this->patientOptions($component->instance(), 'Petras');

        $this->assertArrayHasKey($archived->id, $shown);
        $this->assertArrayHasKey($otherArchived->id, $others);

        $component->fillForm([
            'show_archived_customers' => false,
            'customer_id' => $archived->id,
        ]);

        $kept = $this->patientOptions($component->instance(), 'Archyvas');

        $this->assertArrayHasKey($archived->id, $kept);
        $this->assertArrayNotHasKey($otherArchived->id, $kept);
    }

    /**
     * @return array<int|string, string>
     */
    private function patientOptions(object $page, string $search): array
    {
        $select = $page->getSchema('mountedActionSchema0')?->getComponent(
            fn (mixed $component): bool => $component instanceof Select && str_ends_with((string) $component->getStatePath(), 'customer_id'),
        );

        $this->assertInstanceOf(Select::class, $select);

        return $select->getSearchResults($search);
    }

    public function test_a_selected_patient_can_be_edited_inside_the_visit_form(): void
    {
        $admin = User::factory()->create(['roles' => [UserRole::Admin]]);
        $customer = Customer::query()->create([
            'name' => 'Tomas',
            'surname' => 'Šliogeris',
            'phone' => '+37060322940',
            'email' => 'tomas@example.test',
            'accept_sms' => false,
            'status' => CustomerStatus::Active,
        ]);
        $this->actingAs($admin);

        $component = Livewire::test(Calendar::class)
            ->mountAction('createVisit')
            ->fillForm(['customer_id' => $customer->id])
            ->callFormComponentAction('customerVisitsLink', 'editCustomer', [], [], 'mountedActionSchema0')
            ->assertSchemaStateSet([
                'editing_customer' => true,
                'edit_customer.name' => 'Tomas',
                'edit_customer.phone' => '+37060322940',
            ])
            ->fillForm([
                'edit_customer' => [
                    'name' => 'Tomas',
                    'surname' => 'Šliogeris',
                    'phone' => '+37060000000',
                    'email' => 'tomas@example.test',
                    'accept_sms' => true,
                ],
            ])
            ->callFormComponentAction('editCustomerActions', 'saveEditedCustomer', [], [], 'mountedActionSchema0')
            ->assertHasNoFormErrors()
            ->assertSchemaStateSet([
                'customer_id' => $customer->id,
                'editing_customer' => false,
            ]);

        $customer->refresh();

        $this->assertSame('+37060000000', $customer->phone);
        $this->assertTrue($customer->accept_sms);
        $this->assertSame(CustomerStatus::Active, $customer->status);

        $select = $component->instance()->getSchema('mountedActionSchema0')?->getComponent(
            fn (mixed $field): bool => $field instanceof Select && str_ends_with((string) $field->getStatePath(), 'customer_id'),
        );

        $this->assertSame('Tomas Šliogeris (+37060000000)', $select->getOptionLabel());
    }

    public function test_a_patient_is_not_created_without_a_name_and_surname(): void
    {
        $admin = User::factory()->create(['roles' => [UserRole::Admin]]);
        $this->actingAs($admin);

        Livewire::test(Calendar::class)
            ->mountAction('createVisit')
            ->fillForm([
                'creating_customer' => true,
                'new_customer' => [
                    'name' => '',
                    'surname' => '',
                ],
            ])
            ->callFormComponentAction('newCustomerActions', 'saveNewCustomer', [], [], 'mountedActionSchema0')
            ->assertHasFormErrors([
                'new_customer.name',
                'new_customer.surname',
            ]);

        $this->assertSame(0, Customer::query()->count());
    }
}
