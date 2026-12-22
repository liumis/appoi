<?php

namespace Tests\Feature;

use App\Enums\CustomerStatus;
use App\Enums\UserRole;
use App\Filament\Resources\Visits\Pages\ListVisits;
use App\Filament\Resources\Visits\VisitResource;
use App\Models\Customer;
use App\Models\User;
use App\Models\Visit;
use App\Models\VisitType;
use Filament\Forms\Components\Select;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class VisitListTest extends TestCase
{
    use RefreshDatabase;

    public function test_visit_menu_counts_only_future_visits(): void
    {
        $admin = User::factory()->create(['roles' => [UserRole::Admin]]);
        $doctor = User::factory()->create(['roles' => [UserRole::Doctor]]);
        $cabinet = User::factory()->create(['roles' => [UserRole::Room]]);
        $patient = Customer::query()->create(['name' => 'Simonas', 'surname' => 'Stankaitis']);
        $type = VisitType::query()->create(['name' => 'Plombavimas', 'color' => '#bd2f97', 'default_time' => 30]);

        $this->visit($admin, $doctor, $cabinet, $patient, $type, now()->subDay()->toDateTimeString(), now()->subDay()->addHour()->toDateTimeString());
        $this->visit($admin, $doctor, $cabinet, $patient, $type, now()->addDay()->toDateTimeString(), now()->addDay()->addHour()->toDateTimeString());

        $this->assertSame('1', VisitResource::getNavigationBadge());
    }

    public function test_visits_can_be_filtered_by_date_patient_doctor_and_type(): void
    {
        $admin = User::factory()->create(['roles' => [UserRole::Admin]]);
        $doctor = User::factory()->create(['name' => 'Agnė', 'surname' => 'Markevičienė', 'roles' => [UserRole::Doctor]]);
        $otherDoctor = User::factory()->create(['roles' => [UserRole::Doctor]]);
        $cabinet = User::factory()->create(['roles' => [UserRole::Room]]);
        $patient = Customer::query()->create(['name' => 'Simonas', 'surname' => 'Stankaitis']);
        $otherPatient = Customer::query()->create(['name' => 'Jonas', 'surname' => 'Jonaitis']);
        $type = VisitType::query()->create(['name' => 'Plombavimas', 'color' => '#bd2f97', 'default_time' => 30]);
        $otherType = VisitType::query()->create(['name' => 'Konsultacija', 'color' => '#3a87ad', 'default_time' => 15]);

        $match = $this->visit($admin, $doctor, $cabinet, $patient, $type, '2026-11-17 08:30:00', '2026-11-17 09:15:00');
        $otherDay = $this->visit($admin, $doctor, $cabinet, $patient, $type, '2026-11-19 08:30:00', '2026-11-19 09:15:00');
        $otherPatientVisit = $this->visit($admin, $doctor, $cabinet, $otherPatient, $type, '2026-11-17 10:00:00', '2026-11-17 10:30:00');
        $otherDoctorVisit = $this->visit($admin, $otherDoctor, $cabinet, $patient, $type, '2026-11-17 11:00:00', '2026-11-17 11:30:00');
        $otherTypeVisit = $this->visit($admin, $doctor, $cabinet, $patient, $otherType, '2026-11-17 12:00:00', '2026-11-17 12:30:00');

        $this->actingAs($admin);

        Livewire::test(ListVisits::class)
            ->set('activeTab', 'past')
            ->filterTable('visit_date', ['from' => '2026-11-17', 'until' => '2026-11-17'])
            ->assertCanSeeTableRecords([$match, $otherPatientVisit, $otherDoctorVisit, $otherTypeVisit])
            ->assertCanNotSeeTableRecords([$otherDay])
            ->filterTable('customer_id', ['value' => $patient->id])
            ->assertCanSeeTableRecords([$match, $otherDoctorVisit, $otherTypeVisit])
            ->assertCanNotSeeTableRecords([$otherPatientVisit, $otherDay])
            ->filterTable('doctor_id', ['value' => $doctor->id])
            ->assertCanSeeTableRecords([$match, $otherTypeVisit])
            ->assertCanNotSeeTableRecords([$otherDoctorVisit])
            ->filterTable('visit_type_id', $type->id)
            ->assertCanSeeTableRecords([$match])
            ->assertCanNotSeeTableRecords([$otherTypeVisit, $otherDay, $otherPatientVisit, $otherDoctorVisit]);
    }

    public function test_visits_can_be_filtered_by_cabinet(): void
    {
        $admin = User::factory()->create(['roles' => [UserRole::Admin]]);
        $doctor = User::factory()->create(['roles' => [UserRole::Doctor]]);
        $cabinet = User::factory()->create(['name' => '1.', 'roles' => [UserRole::Room]]);
        $otherCabinet = User::factory()->create(['name' => '2.', 'roles' => [UserRole::Room]]);
        $patient = Customer::query()->create(['name' => 'Simonas', 'surname' => 'Stankaitis']);
        $type = VisitType::query()->create(['name' => 'Plombavimas', 'color' => '#bd2f97', 'default_time' => 30]);

        $match = $this->visit($admin, $doctor, $cabinet, $patient, $type, '2026-11-17 08:30:00', '2026-11-17 09:15:00');
        $other = $this->visit($admin, $doctor, $otherCabinet, $patient, $type, '2026-11-17 10:00:00', '2026-11-17 10:30:00');

        $this->actingAs($admin);

        Livewire::test(ListVisits::class)
            ->set('activeTab', 'past')
            ->assertSee('Kabinetas')
            ->assertSee('Gydytojas')
            ->assertSee('Pacientas')
            ->assertSee('Nuo')
            ->assertSee('Iki')
            ->filterTable('cabinet_id', ['value' => [$cabinet->id]])
            ->assertCanSeeTableRecords([$match])
            ->assertCanNotSeeTableRecords([$other]);
    }

    public function test_visit_period_tabs_split_future_and_past_visits(): void
    {
        $admin = User::factory()->create(['roles' => [UserRole::Admin]]);
        $doctor = User::factory()->create(['roles' => [UserRole::Doctor]]);
        $cabinet = User::factory()->create(['roles' => [UserRole::Room]]);
        $patient = Customer::query()->create(['name' => 'Simonas', 'surname' => 'Stankaitis']);
        $type = VisitType::query()->create(['name' => 'Plombavimas', 'color' => '#bd2f97', 'default_time' => 30]);

        $past = $this->visit($admin, $doctor, $cabinet, $patient, $type, now()->subHour()->toDateTimeString(), now()->subHour()->addMinutes(30)->toDateTimeString());
        $future = $this->visit($admin, $doctor, $cabinet, $patient, $type, now()->addHour()->toDateTimeString(), now()->addHour()->addMinutes(30)->toDateTimeString());

        $this->actingAs($admin);

        Livewire::test(ListVisits::class)
            ->assertSet('activeTab', 'future')
            ->assertSee('Būsimi vizitai')
            ->assertSee('Buvę vizitai')
            ->assertCanSeeTableRecords([$future])
            ->assertCanNotSeeTableRecords([$past])
            ->set('activeTab', 'past')
            ->assertCanSeeTableRecords([$past])
            ->assertCanNotSeeTableRecords([$future]);
    }

    public function test_patient_popup_link_shows_future_visits_until_history_is_checked(): void
    {
        $admin = User::factory()->create(['roles' => [UserRole::Admin]]);
        $doctor = User::factory()->create(['name' => 'Agnė', 'surname' => 'Markevičienė', 'roles' => [UserRole::Doctor]]);
        $otherDoctor = User::factory()->create(['name' => 'Rūta', 'surname' => 'Kita', 'roles' => [UserRole::Doctor]]);
        $cabinet = User::factory()->create(['roles' => [UserRole::Room]]);
        $patient = Customer::query()->create(['name' => 'Simonas', 'surname' => 'Stankaitis']);
        $type = VisitType::query()->create(['name' => 'Plombavimas', 'color' => '#bd2f97', 'default_time' => 30]);
        $otherType = VisitType::query()->create(['name' => 'Konsultacija', 'color' => '#3a87ad', 'default_time' => 15]);

        $past = $this->visit($admin, $doctor, $cabinet, $patient, $type, now()->subHour()->toDateTimeString(), now()->subHour()->addMinutes(30)->toDateTimeString());
        $future = $this->visit($admin, $doctor, $cabinet, $patient, $type, now()->addHour()->toDateTimeString(), now()->addHour()->addMinutes(30)->toDateTimeString());
        $otherDoctorFuture = $this->visit($admin, $otherDoctor, $cabinet, $patient, $otherType, now()->addHours(2)->toDateTimeString(), now()->addHours(2)->addMinutes(30)->toDateTimeString());

        $this->actingAs($admin);

        $list = Livewire::test(ListVisits::class)
            ->filterTable('customer_id', ['value' => $patient->id])
            ->filterTable('visit_date', ['scope' => 'future'])
            ->assertSee('Rodyti istorinius duomenis')
            ->assertCanSeeTableRecords([$future, $otherDoctorFuture])
            ->assertCanNotSeeTableRecords([$past])
            ->filterTable('visit_date', ['scope' => 'future', 'show_history' => true])
            ->assertCanSeeTableRecords([$past, $future, $otherDoctorFuture]);

        $html = $list->html();

        $this->assertMatchesRegularExpression(
            '/wire:key="[^"]*table\.records\.'.$past->getKey().'"[\s\S]{0,500}class="[^"]*visit-past/',
            $html,
        );
        $this->assertDoesNotMatchRegularExpression(
            '/wire:key="[^"]*table\.records\.'.$future->getKey().'"[\s\S]{0,500}class="[^"]*visit-past/',
            $html,
        );

        Livewire::test(ListVisits::class)
            ->filterTable('doctor_id', ['value' => [$doctor->id, $otherDoctor->id]])
            ->assertCanSeeTableRecords([$future, $otherDoctorFuture])
            ->assertCanNotSeeTableRecords([$past])
            ->filterTable('visit_type_id', [$type->id, $otherType->id])
            ->assertCanSeeTableRecords([$future, $otherDoctorFuture])
            ->filterTable('doctor_id', ['value' => [$otherDoctor->id]])
            ->assertCanSeeTableRecords([$otherDoctorFuture])
            ->assertCanNotSeeTableRecords([$past, $future])
            ->filterTable('visit_type_id', [$type->id])
            ->assertCanNotSeeTableRecords([$otherDoctorFuture]);
    }

    public function test_visit_patient_filter_hides_archived_patients_until_the_checkbox_is_checked(): void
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

        $this->actingAs($admin);

        $component = Livewire::test(ListVisits::class);
        $hidden = $this->patientFilterOptions($component->instance(), 'Jonas');

        $this->assertArrayHasKey($active->id, $hidden);
        $this->assertArrayNotHasKey($archived->id, $hidden);

        $component->set('tableFilters.customer_id.show_archived', true);

        $shown = $this->patientFilterOptions($component->instance(), 'Jonas');

        $this->assertArrayHasKey($archived->id, $shown);
    }

    /**
     * @return array<int|string, string>
     */
    private function patientFilterOptions(object $page, string $search): array
    {
        $select = $page->getTable()->getFiltersForm()->getComponent(
            fn (mixed $component): bool => $component instanceof Select && str_ends_with((string) $component->getStatePath(), 'customer_id.value'),
        );

        $this->assertInstanceOf(Select::class, $select);

        return $select->getSearchResults($search);
    }

    public function test_print_sheet_lists_the_filtered_visits_without_row_actions(): void
    {
        $admin = User::factory()->create(['roles' => [UserRole::Admin]]);
        $doctor = User::factory()->create(['name' => 'Agnė', 'surname' => 'Markevičienė', 'roles' => [UserRole::Doctor]]);
        $otherDoctor = User::factory()->create(['name' => 'Rūta', 'surname' => 'Kita', 'roles' => [UserRole::Doctor]]);
        $cabinet = User::factory()->create(['name' => '1.', 'roles' => [UserRole::Room]]);
        $patient = Customer::query()->create(['name' => 'Simonas', 'surname' => 'Stankaitis']);
        $otherPatient = Customer::query()->create(['name' => 'Jonas', 'surname' => 'Jonaitis']);
        $type = VisitType::query()->create(['name' => 'Plombavimas', 'color' => '#bd2f97', 'default_time' => 30]);
        $comment = 'Skauda žandikaulį ir reikia ilgesnio komentaro spausdinimui';

        $match = $this->visit($admin, $doctor, $cabinet, $patient, $type, '2026-11-17 08:30:00', '2026-11-17 09:15:00');
        $match->update(['comment' => $comment]);
        $this->visit($admin, $otherDoctor, $cabinet, $otherPatient, $type, '2026-11-17 10:00:00', '2026-11-17 10:30:00');

        $this->actingAs($admin);

        Livewire::test(ListVisits::class)
            ->set('activeTab', 'past')
            ->filterTable('doctor_id', ['value' => [$doctor->id]])
            ->call('printVisits')
            ->assertSet('printing', true)
            ->assertSeeHtml('class="visit-print-sheet"')
            ->assertSee('Agnė Markevičienė')
            ->assertSee($comment)
            ->assertSee('2026-11-17 08:30')
            ->assertDontSee('Jonas Jonaitis')
            ->call('finishPrint')
            ->assertSet('printing', false)
            ->assertDontSeeHtml('class="visit-print-sheet"');
    }

    public function test_print_sheet_includes_only_the_checked_columns(): void
    {
        $admin = User::factory()->create(['roles' => [UserRole::Admin]]);
        $doctor = User::factory()->create(['name' => 'Agnė', 'surname' => 'Markevičienė', 'roles' => [UserRole::Doctor]]);
        $cabinet = User::factory()->create(['name' => '1.', 'roles' => [UserRole::Room]]);
        $patient = Customer::query()->create(['name' => 'Simonas', 'surname' => 'Stankaitis']);
        $type = VisitType::query()->create(['name' => 'Plombavimas', 'color' => '#bd2f97', 'default_time' => 30]);

        $this->visit($admin, $doctor, $cabinet, $patient, $type, '2026-11-17 08:30:00', '2026-11-17 09:15:00');

        $this->actingAs($admin);

        $this->assertSame('Stulpeliai', __('filament-tables::table.column_manager.heading'));
        $this->assertSame('Taikyti stulpelius', __('filament-tables::table.column_manager.actions.apply.label'));
        $this->assertSame('Atstatyti', __('filament-tables::table.column_manager.actions.reset.label'));
        $this->assertSame('Ieškoti', __('filament-tables::table.fields.search.placeholder'));

        $list = Livewire::test(ListVisits::class)
            ->set('activeTab', 'past');

        $columns = $list->instance()->tableColumns;

        foreach ($columns as $column) {
            if ($column['name'] === 'visit_starts') {
                $this->assertFalse($column['isToggleable']);
            }

            if (in_array($column['name'], ['doctor.name', 'visitType.name', 'customer_informed'], true)) {
                $this->assertTrue($column['isToggleable']);
            }
        }

        foreach ($columns as &$column) {
            if (in_array($column['name'], ['doctor.name', 'visitType.name', 'customer_informed'], true)) {
                $column['isToggled'] = false;
            }
        }
        unset($column);

        $list->set('tableColumns', $columns)
            ->call('applyTableColumnManager')
            ->call('printVisits')
            ->assertSeeHtml('class="visit-print-sheet"')
            ->assertSeeHtml('>Pradžia</th>')
            ->assertSeeHtml('>Pacientas</th>')
            ->assertDontSeeHtml('>Gydytojas</th>')
            ->assertDontSeeHtml('>Tipas</th>')
            ->assertDontSeeHtml('>Patvirtinimas</th>')
            ->assertSee('Simonas Stankaitis');
    }

    public function test_print_sheet_is_not_prepared_when_the_list_is_empty(): void
    {
        $admin = User::factory()->create(['roles' => [UserRole::Admin]]);

        $this->actingAs($admin);

        Livewire::test(ListVisits::class)
            ->call('printVisits')
            ->assertSet('printing', false)
            ->assertNotified('Nėra ką spausdinti');
    }

    public function test_admin_can_list_deleted_visits_with_a_checkbox(): void
    {
        $admin = User::factory()->create(['roles' => [UserRole::Admin]]);
        $manager = User::factory()->create(['roles' => [UserRole::Manager]]);
        $doctor = User::factory()->create(['roles' => [UserRole::Doctor]]);
        $cabinet = User::factory()->create(['roles' => [UserRole::Room]]);
        $patient = Customer::query()->create(['name' => 'Simonas', 'surname' => 'Stankaitis']);
        $type = VisitType::query()->create(['name' => 'Plombavimas', 'color' => '#bd2f97', 'default_time' => 30]);
        $live = $this->visit($admin, $doctor, $cabinet, $patient, $type, now()->addDay()->toDateTimeString(), now()->addDay()->addHour()->toDateTimeString());
        $deleted = $this->visit($admin, $doctor, $cabinet, $patient, $type, now()->addDays(2)->toDateTimeString(), now()->addDays(2)->addHour()->toDateTimeString());
        $deleted->delete();

        $this->actingAs($admin);

        Livewire::test(ListVisits::class)
            ->assertCanSeeTableRecords([$live])
            ->assertCanNotSeeTableRecords([$deleted])
            ->assertSee('Rodyti ištrintus')
            ->filterTable('trashed', true)
            ->assertCanSeeTableRecords([$live, $deleted])
            ->assertTableActionHidden('edit', $deleted)
            ->assertTableActionHidden('delete', $deleted);

        $this->actingAs($manager);

        Livewire::test(ListVisits::class)
            ->assertDontSee('Rodyti ištrintus')
            ->assertCanNotSeeTableRecords([$deleted]);
    }

    public function test_double_click_saves_the_visit_comment(): void
    {
        $admin = User::factory()->create(['roles' => [UserRole::Admin]]);
        $doctor = User::factory()->create(['roles' => [UserRole::Doctor]]);
        $cabinet = User::factory()->create(['roles' => [UserRole::Room]]);
        $patient = Customer::query()->create(['name' => 'Simonas', 'surname' => 'Stankaitis']);
        $type = VisitType::query()->create(['name' => 'Plombavimas', 'color' => '#bd2f97', 'default_time' => 30]);
        $visit = $this->visit($admin, $doctor, $cabinet, $patient, $type, '2026-11-17 08:30:00', '2026-11-17 09:15:00');
        $visit->update(['comment' => 'Senas']);

        $this->actingAs($admin);

        Livewire::test(ListVisits::class)
            ->call('saveVisitComment', $visit->id, 'comment', 'Atvyks vėliau')
            ->call('saveVisitComment', $visit->id, 'doctor_id', '1')
            ->assertOk();

        $visit->refresh();

        $this->assertSame('Atvyks vėliau', $visit->comment);
        $this->assertSame($doctor->id, $visit->doctor_id);

        Livewire::test(ListVisits::class)
            ->call('saveVisitComment', $visit->id, 'comment', '   ')
            ->assertOk();

        $this->assertNull($visit->refresh()->comment);
    }

    private function visit(User $author, User $doctor, User $cabinet, Customer $customer, VisitType $type, string $start, string $end): Visit
    {
        return Visit::query()->create([
            'author_id' => $author->id,
            'doctor_id' => $doctor->id,
            'cabinet_id' => $cabinet->id,
            'customer_id' => $customer->id,
            'visit_type_id' => $type->id,
            'visit_starts' => $start,
            'visit_ends' => $end,
        ]);
    }
}
