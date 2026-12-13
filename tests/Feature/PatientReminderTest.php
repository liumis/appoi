<?php

namespace Tests\Feature;

use App\Enums\CustomerStatus;
use App\Enums\UserRole;
use App\Filament\Pages\Reminders;
use App\Filament\Resources\Customers\CustomerResource;
use App\Filament\Resources\Customers\Pages\EditCustomer;
use App\Filament\Resources\Visits\Pages\EditVisit;
use App\Models\Customer;
use App\Models\User;
use App\Models\Visit;
use App\Models\VisitType;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Tests\TestCase;

class PatientReminderTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_visit_reminder_is_stored_on_the_patient(): void
    {
        $admin = User::factory()->create(['roles' => [UserRole::Admin]]);
        $doctor = User::factory()->create(['roles' => [UserRole::Doctor]]);
        $cabinet = User::factory()->create(['roles' => [UserRole::Room]]);
        $customer = Customer::query()->create([
            'name' => 'Orinta',
            'surname' => 'Prelgauskienė',
            'reminder_on' => '2026-12-01',
            'reminder' => 'Paskambinti dėl higienos',
        ]);
        $type = VisitType::query()->create(['name' => 'Higiena', 'color' => '#336699', 'default_time' => 30]);
        $visit = Visit::query()->create([
            'author_id' => $admin->id,
            'cabinet_id' => $cabinet->id,
            'doctor_id' => $doctor->id,
            'customer_id' => $customer->id,
            'visit_type_id' => $type->id,
            'visit_starts' => '2026-11-21 08:15:00',
            'visit_ends' => '2026-11-21 08:45:00',
            'comment' => 'Vizito pastaba',
        ]);

        $this->actingAs($admin);

        $editor = Livewire::test(EditVisit::class, ['record' => $visit->id])
            ->assertSee('Priminimas');
        $this->assertMatchesRegularExpression('/Priminimas[\s\S]{0,500}fi-badge-label">\s*1\s*</', $editor->html());

        $editor
            ->assertSchemaStateSet([
                'reminder_on' => '2026-12-01',
                'reminder' => 'Paskambinti dėl higienos',
            ])
            ->fillForm([
                'reminder_on' => '2027-01-15',
                'reminder' => 'Kviesti kontrolę',
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $customer->refresh();
        $visit->refresh();

        $this->assertSame('2027-01-15', $customer->reminder_on?->toDateString());
        $this->assertSame('Kviesti kontrolę', $customer->reminder);
        $this->assertSame('Vizito pastaba', $visit->comment);
        $this->assertArrayNotHasKey('reminder', $visit->getAttributes());

        Livewire::test(EditCustomer::class, ['record' => $customer->id])
            ->assertSchemaStateSet([
                'reminder_on' => '2027-01-15',
                'reminder' => 'Kviesti kontrolę',
            ]);
    }

    public function test_the_reminder_list_shows_due_patients_and_opens_the_card(): void
    {
        $admin = User::factory()->create(['roles' => [UserRole::Admin]]);
        $overdue = Customer::query()->create([
            'name' => 'Rima',
            'surname' => 'Žemeckienė',
            'phone' => '+37061111111',
            'reminder_on' => now()->subDays(2)->toDateString(),
            'reminder' => 'Vėluoja kontrolė',
        ]);
        $today = Customer::query()->create([
            'name' => 'Jolita',
            'surname' => 'Galskė',
            'phone' => '+37062222222',
            'reminder_on' => now()->toDateString(),
            'reminder' => 'Šiandien skambinti',
        ]);
        $upcoming = Customer::query()->create([
            'name' => 'Gediminas',
            'surname' => 'Stuogis',
            'phone' => '+37063333333',
            'reminder_on' => now()->addDays(5)->toDateString(),
            'reminder' => 'Artėja higiena',
        ]);
        $withoutReminder = Customer::query()->create([
            'name' => 'Orinta',
            'surname' => 'Prelgauskienė',
        ]);
        $archived = Customer::query()->create([
            'name' => 'Kazimieras',
            'surname' => 'Šalkauskas',
            'status' => CustomerStatus::Archived,
            'reminder_on' => now()->subDay()->toDateString(),
            'reminder' => 'Archyvo priminimas',
        ]);

        $this->actingAs($admin);

        $this->assertSame('3', Reminders::getNavigationBadge());

        Livewire::test(Reminders::class)
            ->assertCanSeeTableRecords([$overdue, $today, $upcoming])
            ->assertCanNotSeeTableRecords([$withoutReminder, $archived])
            ->assertSeeInOrder(['Žemeckienė', 'Galskė', 'Stuogis'])
            ->assertSee('+37061111111')
            ->assertSee('Vėluoja kontrolė')
            ->assertSeeHtml(CustomerResource::getUrl('edit', ['record' => $overdue]));

        Livewire::test(Reminders::class)
            ->callTableAction('edit', $overdue, data: [
                'reminder_on' => now()->addMonth()->toDateString(),
                'reminder' => 'Pakeistas tekstas',
            ])
            ->assertHasNoTableActionErrors();

        $overdue->refresh();
        $this->assertSame(now()->addMonth()->toDateString(), $overdue->reminder_on?->toDateString());
        $this->assertSame('Pakeistas tekstas', $overdue->reminder);

        Livewire::test(Reminders::class)
            ->callTableAction('clear', $overdue)
            ->assertCanNotSeeTableRecords([$overdue]);

        $overdue->refresh();
        $this->assertNull($overdue->reminder_on);
        $this->assertNull($overdue->reminder);
        $this->assertSame('Rima', $overdue->name);
    }

    public function test_reminder_filters_narrow_the_list_and_overdue_rows_are_marked(): void
    {
        Carbon::setTestNow('2026-11-22 12:00:00');

        $admin = User::factory()->create(['roles' => [UserRole::Admin]]);
        $overdue = Customer::query()->create([
            'name' => 'Rima',
            'surname' => 'Žemeckienė',
            'reminder_on' => '2026-11-20',
            'reminder' => 'Vėluoja šią savaitę',
        ]);
        $older = Customer::query()->create([
            'name' => 'Kazimieras',
            'surname' => 'Šalkauskas',
            'reminder_on' => '2026-10-01',
            'reminder' => 'Vėluoja iš praėjusio mėnesio',
        ]);
        $today = Customer::query()->create([
            'name' => 'Jolita',
            'surname' => 'Galskė',
            'reminder_on' => '2026-11-22',
            'reminder' => 'Šiandien skambinti',
        ]);
        $thisMonth = Customer::query()->create([
            'name' => 'Gediminas',
            'surname' => 'Stuogis',
            'reminder_on' => '2026-11-27',
            'reminder' => 'Vėliau šį mėnesį',
        ]);
        $nextMonth = Customer::query()->create([
            'name' => 'Orinta',
            'surname' => 'Prelgauskienė',
            'reminder_on' => '2026-12-15',
            'reminder' => 'Kitas mėnuo',
        ]);

        $this->actingAs($admin);

        $list = Livewire::test(Reminders::class)
            ->assertSet('tableFilters.reminder_on.until', fn (mixed $value): bool => Carbon::parse($value)->toDateString() === '2027-02-22')
            ->assertSee('Vėluojantys')
            ->assertSee('Šiandienos')
            ->assertSee('Šios savaitės')
            ->assertSee('Šio mėnesio')
            ->assertSee('Nuo')
            ->assertSee('Iki');

        $this->assertSame(2, substr_count($list->html(), 'reminder-overdue-date'));

        $list
            ->filterTable('period', ['value' => 'overdue'])
            ->assertCanSeeTableRecords([$overdue, $older])
            ->assertCanNotSeeTableRecords([$today, $thisMonth, $nextMonth])
            ->filterTable('period', ['value' => 'today'])
            ->assertCanSeeTableRecords([$today])
            ->assertCanNotSeeTableRecords([$overdue, $older, $thisMonth, $nextMonth])
            ->assertDontSeeHtml('reminder-overdue')
            ->filterTable('period', ['value' => 'week'])
            ->assertCanSeeTableRecords([$overdue, $today])
            ->assertCanNotSeeTableRecords([$older, $thisMonth, $nextMonth])
            ->filterTable('period', ['value' => 'month'])
            ->assertCanSeeTableRecords([$overdue, $today, $thisMonth])
            ->assertCanNotSeeTableRecords([$older, $nextMonth])
            ->resetTableFilters()
            ->filterTable('customer_id', ['value' => $older->id])
            ->assertCanSeeTableRecords([$older])
            ->assertCanNotSeeTableRecords([$overdue, $today, $thisMonth, $nextMonth])
            ->resetTableFilters()
            ->filterTable('reminder_on', [
                'from' => '2026-11-23',
                'until' => '2026-11-30',
            ])
            ->assertCanSeeTableRecords([$thisMonth])
            ->assertCanNotSeeTableRecords([$overdue, $older, $today, $nextMonth]);

        Carbon::setTestNow();
    }

    public function test_a_reminder_can_be_filtered_by_doctor_and_opens_a_visit_for_that_patient(): void
    {
        $admin = User::factory()->create(['roles' => [UserRole::Admin]]);
        $doctor = User::factory()->create([
            'name' => 'Agnė',
            'surname' => 'Markevičienė',
            'roles' => [UserRole::Doctor],
        ]);
        $other = User::factory()->create([
            'name' => 'Daiva',
            'surname' => 'Sabaliauskienė',
            'roles' => [UserRole::Doctor],
        ]);
        $patient = Customer::query()->create([
            'name' => 'Orinta',
            'surname' => 'Prelgauskienė',
            'phone' => '+37060000001',
            'reminder_on' => now()->addDays(3)->toDateString(),
            'reminder' => 'Kontrolė',
        ]);
        $elsewhere = Customer::query()->create([
            'name' => 'Rima',
            'surname' => 'Žemeckienė',
            'reminder_on' => now()->addDays(4)->toDateString(),
            'reminder' => 'Kitas gydytojas',
            'reminder_doctor_id' => $other->id,
        ]);

        $this->actingAs($admin);

        Livewire::test(Reminders::class)
            ->callTableAction('edit', $patient, data: [
                'reminder_on' => $patient->reminder_on->toDateString(),
                'reminder_doctor_id' => $doctor->id,
                'reminder' => 'Kontrolė',
            ])
            ->assertHasNoTableActionErrors();

        $patient->refresh();
        $this->assertSame($doctor->id, $patient->reminder_doctor_id);

        Livewire::test(Reminders::class)
            ->filterTable('reminder_doctor_id', ['value' => $doctor->id])
            ->assertCanSeeTableRecords([$patient])
            ->assertCanNotSeeTableRecords([$elsewhere])
            ->callTableAction('register', $patient)
            ->assertActionMounted('createVisit')
            ->assertSchemaStateSet([
                'customer_id' => $patient->id,
                'doctor_id' => $doctor->id,
                'editing_customer' => true,
                'edit_customer.name' => 'Orinta',
                'edit_customer.phone' => '+37060000001',
                'reminder' => 'Kontrolė',
                'reminder_doctor_id' => $doctor->id,
            ]);
    }
}
