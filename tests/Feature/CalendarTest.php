<?php

namespace Tests\Feature;

use App\Enums\CustomerInformed;
use App\Enums\ScheduleType;
use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Filament\Forms\InlineCustomer;
use App\Filament\Pages\Calendar;
use App\Filament\Resources\Visits\Pages\CreateVisit;
use App\Filament\Resources\Visits\Pages\EditVisit;
use App\Models\Customer;
use App\Models\Note;
use App\Models\User;
use App\Models\Visit;
use App\Models\VisitType;
use App\Models\WorkSchedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Js;
use Livewire\Livewire;
use Tests\TestCase;

class CalendarTest extends TestCase
{
    use RefreshDatabase;

    public function test_doctors_are_listed_alphabetically(): void
    {
        $admin = User::factory()->create(['name' => 'Admin', 'surname' => 'Vartotojas', 'roles' => [UserRole::Admin]]);
        User::factory()->create(['name' => 'Paulius', 'surname' => 'Petravičius', 'roles' => [UserRole::Doctor]]);
        User::factory()->create(['name' => 'Agnė', 'surname' => 'Markevičienė', 'roles' => [UserRole::Doctor]]);
        User::factory()->create(['name' => 'Ernestas', 'surname' => 'Dapkus', 'roles' => [UserRole::Doctor]]);

        $this->actingAs($admin);

        $names = User::query()
            ->whereJsonContains('roles', UserRole::Doctor->value)
            ->ordered()
            ->get()
            ->map(fn (User $user): string => $user->displayName())
            ->all();

        $this->assertSame([
            'Agnė Markevičienė',
            'Ernestas Dapkus',
            'Paulius Petravičius',
        ], $names);
    }

    public function test_cabinets_are_listed_in_numeric_order(): void
    {
        $admin = User::factory()->create(['roles' => [UserRole::Admin]]);
        User::factory()->create(['name' => '2.', 'surname' => 'Kabinetas', 'roles' => [UserRole::Room]]);
        User::factory()->create(['name' => '1.', 'surname' => 'Kabinetas', 'roles' => [UserRole::Room]]);
        User::factory()->create(['name' => '10.', 'surname' => 'Kabinetas', 'roles' => [UserRole::Room]]);
        User::factory()->create(['name' => '3.', 'surname' => 'Kabinetas', 'roles' => [UserRole::Room]]);

        $this->actingAs($admin);

        Livewire::test(Calendar::class)
            ->assertSeeInOrder(['1. Kabinetas', '2. Kabinetas', '3. Kabinetas', '10. Kabinetas']);
    }

    public function test_filtered_doctor_name_is_shown_in_the_browser_title(): void
    {
        $admin = User::factory()->create(['roles' => [UserRole::Admin]]);
        $first = User::factory()->create([
            'name' => 'Agne',
            'surname' => 'Markeviciene',
            'roles' => [UserRole::Doctor],
        ]);
        $second = User::factory()->create([
            'name' => 'Aiste',
            'surname' => 'Lukosiunaite',
            'roles' => [UserRole::Doctor],
        ]);

        $this->actingAs($admin);

        Livewire::test(Calendar::class)
            ->set('filters.doctor_id', [$first->id, $second->id])
            ->assertJs('document.title = '.Js::from('Agne Markeviciene, Aiste Lukosiunaite - appIO'));

        Livewire::test(Calendar::class)
            ->set('filters.doctor_id', [$first->id])
            ->set('filters.doctor_id', [])
            ->assertJs('document.title = '.Js::from('Kalendorius - appIO'));
    }

    public function test_events_can_be_filtered_by_patient_found_by_name_or_phone(): void
    {
        $admin = User::factory()->create(['roles' => [UserRole::Admin]]);
        $doctor = User::factory()->create(['name' => 'Agnė', 'surname' => 'Markevičienė', 'roles' => [UserRole::Doctor]]);
        $cabinet = User::factory()->create(['roles' => [UserRole::Room]]);
        $customer = Customer::query()->create(['name' => 'Simonas', 'surname' => 'Stankaitis', 'phone' => '+37062406328']);
        $other = Customer::query()->create(['name' => 'Irūnas', 'surname' => 'Litvinskas', 'phone' => '862264526']);
        $type = VisitType::query()->create(['name' => 'Plombavimas', 'color' => '#bd2f97', 'default_time' => 30]);

        $visit = $this->visit($admin, $doctor, $cabinet, $customer, $type, '2026-11-17 08:30:00', '2026-11-17 09:15:00');
        $this->visit($admin, $doctor, $cabinet, $other, $type, '2026-11-17 10:00:00', '2026-11-17 10:30:00');

        $find = fn (string $search, bool $phones = true): array => Customer::query()
            ->matchingSearch($search, $phones)
            ->pluck('id')
            ->all();

        $this->assertSame([$customer->id], $find('Simonas Stank'));
        $this->assertSame([$customer->id], $find('stankaitis simon'));
        $this->assertSame([$customer->id], $find('862406328'));
        $this->assertSame([$customer->id], $find('+370 624'));
        $this->assertSame([$other->id], $find('+37062264526'));
        $this->assertSame([], $find('62406328', false));

        $customer->update(['birthdate' => '1981-04-15']);

        $this->actingAs($admin);

        $this->assertSame('Simonas Stankaitis, 1981-04-15 (+37062406328)', InlineCustomer::optionLabel($customer->fresh()));

        $page = Livewire::test(Calendar::class)->set('filters.customer_id', $customer->id);
        $events = $page->instance()->events('2026-11-16T00:00:00', '2026-11-22T00:00:00');

        $this->assertSame([(string) $visit->id], array_column($events, 'id'));
        $page->assertSee('Paciento vizitai')->assertSee('2026-11-17 08:30 · Agnė Markevičienė');
    }

    public function test_events_can_be_filtered_by_doctor_and_cabinet(): void
    {
        $admin = User::factory()->create([
            'status' => UserStatus::Active,
            'roles' => [UserRole::Admin],
        ]);
        $doctor = User::factory()->create(['roles' => [UserRole::Doctor]]);
        $otherDoctor = User::factory()->create(['roles' => [UserRole::Doctor]]);
        $cabinet = User::factory()->create(['roles' => [UserRole::Room]]);
        $otherCabinet = User::factory()->create(['roles' => [UserRole::Room]]);
        $customer = Customer::query()->create(['name' => 'Simonas', 'surname' => 'Stankaitis', 'phone' => '+37062406328']);
        $type = VisitType::query()->create(['name' => 'Plombavimas', 'color' => '#bd2f97', 'default_time' => 30]);

        $visible = $this->visit($admin, $doctor, $cabinet, $customer, $type, '2026-11-17 08:30:00', '2026-11-17 09:15:00');
        $this->visit($admin, $otherDoctor, $cabinet, $customer, $type, '2026-11-17 10:00:00', '2026-11-17 10:30:00');
        $this->visit($admin, $doctor, $otherCabinet, $customer, $type, '2026-11-17 11:00:00', '2026-11-17 11:30:00');
        $this->visit($admin, $doctor, $cabinet, $customer, $type, '2026-11-24 08:30:00', '2026-11-24 09:00:00');

        $visible->update(['comment' => '  Atsinešti nuotrauką  ']);

        $this->actingAs($admin);

        $events = Livewire::test(Calendar::class)
            ->set('filters.doctor_id', [$doctor->id])
            ->set('filters.cabinet_id', [$cabinet->id])
            ->instance()
            ->events('2026-11-16T00:00:00', '2026-11-22T00:00:00');

        $this->assertIsArray($events);
        $this->assertCount(1, $events);
        $this->assertSame((string) $visible->id, $events[0]['id']);
        $this->assertSame('Simonas Stankaitis', $events[0]['title']);
        $this->assertSame('+37062406328', $events[0]['extendedProps']['phone']);
        $this->assertSame('Atsinešti nuotrauką', $events[0]['extendedProps']['comment']);
        $this->assertSame('#bd2f97', $events[0]['backgroundColor']);
        $this->assertTrue($events[0]['editable']);
    }

    public function test_one_doctor_filter_shows_that_doctors_work_schedule(): void
    {
        $admin = User::factory()->create(['roles' => [UserRole::Admin]]);
        $doctor = User::factory()->create(['roles' => [UserRole::Doctor]]);
        $otherDoctor = User::factory()->create(['roles' => [UserRole::Doctor]]);

        $work = new WorkSchedule(['user_id' => $doctor->id, 'type' => ScheduleType::Work]);
        $work->place(Carbon::parse('2026-11-17 08:00:00'), Carbon::parse('2026-11-17 16:00:00'));
        $work->save();

        $online = new WorkSchedule(['user_id' => $doctor->id, 'type' => ScheduleType::Online]);
        $online->place(Carbon::parse('2026-11-17 16:00:00'), Carbon::parse('2026-11-17 18:00:00'));
        $online->save();

        $this->actingAs($admin);

        $events = Livewire::test(Calendar::class)
            ->set('filters.doctor_id', [$doctor->id])
            ->instance()
            ->events('2026-11-16T00:00:00', '2026-11-22T00:00:00');

        $this->assertCount(1, $events);
        $this->assertSame('schedule-'.$work->id, $events[0]['id']);
        $this->assertSame('background', $events[0]['display']);
        $this->assertSame('2026-11-17T08:00:00', $events[0]['start']);
        $this->assertFalse($events[0]['editable']);

        $hidden = Livewire::test(Calendar::class)
            ->set('filters.doctor_id', [$doctor->id, $otherDoctor->id])
            ->instance()
            ->events('2026-11-16T00:00:00', '2026-11-22T00:00:00');

        $this->assertSame([], $hidden);
    }

    public function test_a_visit_longer_than_a_workday_is_shown_on_its_start(): void
    {
        $admin = User::factory()->create(['roles' => [UserRole::Admin]]);
        $doctor = User::factory()->create(['roles' => [UserRole::Doctor]]);
        $cabinet = User::factory()->create(['roles' => [UserRole::Room]]);
        $customer = Customer::query()->create(['name' => 'Loreta', 'surname' => 'Stasaitienė']);
        $type = VisitType::query()->create(['name' => 'Endodontija', 'color' => '#3a87ad', 'default_time' => 60]);
        $visit = $this->visit($admin, $doctor, $cabinet, $customer, $type, '2025-12-02 16:00:00', '2026-12-02 17:00:00');

        $this->actingAs($admin);

        $events = Livewire::test(Calendar::class)
            ->instance()
            ->events('2026-11-16T00:00:00', '2026-11-22T00:00:00');

        $this->assertCount(1, $events);
        $this->assertSame((string) $visit->id, $events[0]['id']);
        $this->assertSame('2025-12-02T16:00:00', $events[0]['start']);
        $this->assertSame('2025-12-02T17:00:00', $events[0]['end']);
        $this->assertFalse($events[0]['editable']);
        $this->assertSame('2026-12-02 17:00', $events[0]['extendedProps']['storedEnd']);
    }

    public function test_visit_can_be_moved_and_created_from_a_slot(): void
    {
        $admin = User::factory()->create([
            'status' => UserStatus::Active,
            'roles' => [UserRole::Admin],
        ]);
        $doctor = User::factory()->create(['roles' => [UserRole::Doctor]]);
        $cabinet = User::factory()->create(['roles' => [UserRole::Room]]);
        $customer = Customer::query()->create(['name' => 'Simonas', 'surname' => 'Stankaitis']);
        $type = VisitType::query()->create(['name' => 'Plombavimas', 'color' => '#336699', 'default_time' => 45]);
        $visit = $this->visit($admin, $doctor, $cabinet, $customer, $type, '2026-11-17 08:30:00', '2026-11-17 09:15:00');

        $this->actingAs($admin);

        Livewire::test(Calendar::class)
            ->call('moveVisit', $visit->id, '2026-11-18T09:00:00', '2026-11-18T09:45:00')
            ->assertReturned(true);

        $visit->refresh();

        $this->assertSame('2026-11-18 09:00:00', $visit->visit_starts->format('Y-m-d H:i:s'));
        $this->assertSame('2026-11-18 09:45:00', $visit->visit_ends->format('Y-m-d H:i:s'));

        Livewire::test(Calendar::class)
            ->set('filters.doctor_id', [$doctor->id])
            ->set('filters.cabinet_id', [$cabinet->id])
            ->mountAction('createVisit', [
                'start' => '2026-11-19T14:00:00',
                'end' => '2026-11-19T14:15:00',
            ])
            ->assertSchemaStateSet([
                'doctor_id' => $doctor->id,
                'cabinet_id' => $cabinet->id,
            ])
            ->fillForm([
                'customer_id' => $customer->id,
                'visit_type_id' => $type->id,
                'visit_starts' => '2026-11-19 14:00:00',
                'visit_ends' => '2026-11-19 14:45:00',
                'comment' => 'Bendra apžiūra',
                'is_first_visit' => true,
            ])
            ->callMountedAction()
            ->assertHasNoFormErrors();

        $created = Visit::query()->where('comment', 'Bendra apžiūra')->first();

        $this->assertNotNull($created);
        $this->assertSame($admin->id, $created->author_id);
        $this->assertSame($doctor->id, $created->doctor_id);
        $this->assertSame($cabinet->id, $created->cabinet_id);
        $this->assertSame($customer->id, $created->customer_id);
        $this->assertSame('2026-11-19 14:00:00', $created->visit_starts->format('Y-m-d H:i:s'));
        $this->assertSame('2026-11-19 14:45:00', $created->visit_ends->format('Y-m-d H:i:s'));
        $this->assertTrue($created->is_first_visit);
    }

    public function test_the_calendar_can_show_only_first_visits(): void
    {
        $admin = User::factory()->create(['roles' => [UserRole::Admin]]);
        $doctor = User::factory()->create(['roles' => [UserRole::Doctor]]);
        $cabinet = User::factory()->create(['roles' => [UserRole::Room]]);
        $customer = Customer::query()->create(['name' => 'Simonas', 'surname' => 'Stankaitis']);
        $type = VisitType::query()->create(['name' => 'Plombavimas', 'color' => '#336699', 'default_time' => 30]);
        $first = $this->visit($admin, $doctor, $cabinet, $customer, $type, '2026-11-17 08:30:00', '2026-11-17 09:00:00');
        $this->visit($admin, $doctor, $cabinet, $customer, $type, '2026-11-17 10:00:00', '2026-11-17 10:30:00');
        $first->update(['is_first_visit' => true]);

        $this->actingAs($admin);

        $events = Livewire::test(Calendar::class)
            ->set('filters.first_visit', true)
            ->instance()
            ->events('2026-11-16T00:00:00', '2026-11-22T00:00:00');

        $this->assertSame([(string) $first->id], array_column($events, 'id'));
        $this->assertSame(['fc-first-visit'], $events[0]['classNames']);
        $this->assertTrue($events[0]['extendedProps']['firstVisit']);
    }

    public function test_the_calendar_can_filter_events_by_visit_type(): void
    {
        $admin = User::factory()->create(['roles' => [UserRole::Admin]]);
        $doctor = User::factory()->create(['roles' => [UserRole::Doctor]]);
        $cabinet = User::factory()->create(['roles' => [UserRole::Room]]);
        $customer = Customer::query()->create(['name' => 'Simonas', 'surname' => 'Stankaitis']);
        $filling = VisitType::query()->create(['name' => 'Plombavimas', 'color' => '#336699', 'default_time' => 30]);
        $cleaning = VisitType::query()->create(['name' => 'Higiena', 'color' => '#669933', 'default_time' => 45]);
        $matched = $this->visit($admin, $doctor, $cabinet, $customer, $filling, '2026-11-17 08:30:00', '2026-11-17 09:00:00');
        $this->visit($admin, $doctor, $cabinet, $customer, $cleaning, '2026-11-17 10:00:00', '2026-11-17 10:45:00');

        $this->actingAs($admin);

        $events = Livewire::test(Calendar::class)
            ->set('filters.visit_type_id', [$filling->id])
            ->instance()
            ->events('2026-11-16T00:00:00', '2026-11-22T00:00:00');

        $this->assertSame([(string) $matched->id], array_column($events, 'id'));
    }

    public function test_the_address_restores_the_date_view_and_filters(): void
    {
        $admin = User::factory()->create(['roles' => [UserRole::Admin]]);
        $doctor = User::factory()->create(['roles' => [UserRole::Doctor]]);
        $cabinet = User::factory()->create(['roles' => [UserRole::Room]]);
        $customer = Customer::query()->create(['name' => 'Simonas', 'surname' => 'Stankaitis']);
        $type = VisitType::query()->create(['name' => 'Plombavimas', 'color' => '#336699', 'default_time' => 30]);

        $this->actingAs($admin);

        $page = Livewire::withQueryParams([
            'data' => '2026-11-17',
            'vaizdas' => 'diena',
            'gydytojas' => (string) $doctor->id,
            'kabinetas' => (string) $cabinet->id,
            'tipas' => (string) $type->id,
            'pacientas' => (string) $customer->id,
            'archyvas' => '1',
            'pirminiai' => '1',
        ])->test(Calendar::class);

        $page->assertSet('calendarDate', '2026-11-17')
            ->assertSet('calendarView', 'diena')
            ->assertSet('filters.doctor_id', [$doctor->id])
            ->assertSet('filters.cabinet_id', [$cabinet->id])
            ->assertSet('filters.visit_type_id', [$type->id])
            ->assertSet('filters.customer_id', $customer->id)
            ->assertSet('filters.show_archived_doctors', true)
            ->assertSet('filters.first_visit', true)
            ->assertSeeHtml('data-date="2026-11-17"')
            ->assertSeeHtml('data-view="diena"');

        $cleared = Livewire::withQueryParams([])->test(Calendar::class)
            ->set('filters.doctor_id', [$doctor->id])
            ->set('filters.first_visit', false);

        $this->assertSame([
            'gydytojas' => (string) $doctor->id,
            'kabinetas' => '',
            'tipas' => '',
            'pacientas' => '',
            'archyvas' => '',
            'pirminiai' => '',
        ], $cleared->instance()->calendarFilterQuery());
    }

    public function test_visit_form_hides_the_author_and_uses_the_signed_in_user(): void
    {
        $admin = User::factory()->create(['roles' => [UserRole::Admin]]);
        $other = User::factory()->create(['roles' => [UserRole::Admin]]);
        $doctor = User::factory()->create(['roles' => [UserRole::Doctor]]);
        $cabinet = User::factory()->create(['roles' => [UserRole::Room]]);
        $customer = Customer::query()->create(['name' => 'Simonas', 'surname' => 'Stankaitis']);
        $type = VisitType::query()->create(['name' => 'Plombavimas', 'color' => '#336699', 'default_time' => 30]);

        $this->actingAs($admin);

        Livewire::test(CreateVisit::class)
            ->assertDontSee('Autorius')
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

        $created = Visit::query()->where('visit_starts', '2026-11-23 09:00:00')->first();

        $this->assertNotNull($created);
        $this->assertSame($admin->id, $created->author_id);

        $this->actingAs($other);

        Livewire::test(EditVisit::class, ['record' => $created->id])
            ->assertDontSee('Autorius')
            ->fillForm([
                'cabinet_id' => $cabinet->id,
                'doctor_id' => $doctor->id,
                'customer_id' => $customer->id,
                'visit_type_id' => $type->id,
                'visit_starts' => '2026-11-23 09:00:00',
                'visit_ends' => '2026-11-23 09:30:00',
                'comment' => 'Pastaba',
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame($admin->id, $created->refresh()->author_id);
        $this->assertSame('Pastaba', $created->comment);
    }

    public function test_ctrl_click_toggles_the_confirmed_mark(): void
    {
        $admin = User::factory()->create(['roles' => [UserRole::Admin]]);
        $doctor = User::factory()->create(['roles' => [UserRole::Doctor]]);
        $cabinet = User::factory()->create(['roles' => [UserRole::Room]]);
        $customer = Customer::query()->create(['name' => 'Simonas', 'surname' => 'Stankaitis']);
        $type = VisitType::query()->create(['name' => 'Plombavimas', 'color' => '#bd2f97', 'default_time' => 45]);
        $visit = $this->visit($admin, $doctor, $cabinet, $customer, $type, '2026-11-17 08:30:00', '2026-11-17 09:15:00');
        $visit->update(['customer_informed' => CustomerInformed::SmsSent]);

        $this->actingAs($admin);

        $page = Livewire::test(Calendar::class);
        $events = $page->instance()->events('2026-11-16T00:00:00', '2026-11-22T00:00:00');

        $this->assertSame('sms_sent', $events[0]['extendedProps']['informed']);

        $page->call('toggleInformed', $visit->id);
        $visit->refresh();
        $this->assertNull($visit->customer_informed);

        $page->call('toggleInformed', $visit->id);
        $visit->refresh();
        $this->assertSame(CustomerInformed::Confirmed, $visit->customer_informed);
    }

    public function test_shift_click_toggles_arrived_without_changing_confirmation(): void
    {
        $admin = User::factory()->create(['roles' => [UserRole::Admin]]);
        $doctor = User::factory()->create(['roles' => [UserRole::Doctor]]);
        $cabinet = User::factory()->create(['roles' => [UserRole::Room]]);
        $customer = Customer::query()->create(['name' => 'Simonas', 'surname' => 'Stankaitis']);
        $type = VisitType::query()->create(['name' => 'Plombavimas', 'color' => '#bd2f97', 'default_time' => 45]);
        $visit = $this->visit($admin, $doctor, $cabinet, $customer, $type, '2026-11-17 08:30:00', '2026-11-17 09:15:00');
        $visit->update(['customer_informed' => CustomerInformed::SmsSent]);

        $this->actingAs($admin);

        $page = Livewire::test(Calendar::class)
            ->mountAction('editVisit', ['visit' => $visit->id])
            ->assertMountedActionModalSee('Atvyko')
            ->assertSchemaStateSet(['arrived' => false])
            ->mountAction('toggleArrived')
            ->assertActionMounted('editVisit')
            ->assertSchemaStateSet(['arrived' => true]);

        $visit->refresh();
        $this->assertTrue($visit->arrived);
        $this->assertSame(CustomerInformed::SmsSent, $visit->customer_informed);

        $events = $page->instance()->events('2026-11-16T00:00:00', '2026-11-22T00:00:00');
        $this->assertTrue($events[0]['extendedProps']['arrived']);
        $this->assertSame('sms_sent', $events[0]['extendedProps']['informed']);

        $page->call('toggleArrived', $visit->id);
        $visit->refresh();
        $this->assertFalse($visit->arrived);
        $this->assertSame(CustomerInformed::SmsSent, $visit->customer_informed);
    }

    public function test_a_visit_is_deleted_from_its_window_after_confirmation(): void
    {
        $admin = User::factory()->create(['roles' => [UserRole::Admin]]);
        $doctor = User::factory()->create(['roles' => [UserRole::Doctor]]);
        $cabinet = User::factory()->create(['roles' => [UserRole::Room]]);
        $customer = Customer::query()->create(['name' => 'Simonas', 'surname' => 'Stankaitis']);
        $type = VisitType::query()->create(['name' => 'Plombavimas', 'color' => '#bd2f97', 'default_time' => 45]);
        $visit = $this->visit($admin, $doctor, $cabinet, $customer, $type, '2026-11-17 08:30:00', '2026-11-17 09:15:00');

        $this->actingAs($admin);

        Livewire::test(Calendar::class)
            ->mountAction('editVisit', ['visit' => $visit->id])
            ->assertMountedActionModalSee('Atšaukti')
            ->assertMountedActionModalDontSee('Cancel')
            ->mountAction('deleteVisit')
            ->assertMountedActionModalSee('Ištrinti vizitą?')
            ->callMountedAction()
            ->assertNotified('Vizitas ištrintas')
            ->assertDispatched('calendar-refresh');

        $this->assertSoftDeleted($visit);
    }

    public function test_a_day_note_can_be_added_and_counted(): void
    {
        $admin = User::factory()->create([
            'name' => 'Admin',
            'surname' => 'Vartotojas',
            'roles' => [UserRole::Admin],
        ]);

        $this->actingAs($admin);

        Livewire::test(Calendar::class)
            ->mountAction('createNote', ['date' => '2026-11-16'])
            ->fillForm(['message' => 'Laisva po pietų'])
            ->callMountedAction()
            ->assertHasNoFormErrors();

        $note = Note::query()->first();

        $this->assertNotNull($note);
        $this->assertSame('2026-11-16', $note->date->toDateString());
        $this->assertSame($admin->id, $note->user_id);
        $this->assertSame('Laisva po pietų', $note->message);

        $counts = Livewire::test(Calendar::class)
            ->instance()
            ->noteCounts(['2026-11-16', '2026-11-17']);

        $this->assertSame(1, $counts['2026-11-16']['count']);
        $this->assertSame('Laisva po pietų', $counts['2026-11-16']['notes'][0]['message']);
        $this->assertSame(0, $counts['2026-11-17']['count']);
        $this->assertSame([], $counts['2026-11-17']['notes']);

        Livewire::test(Calendar::class)
            ->call('deleteNote', $note->id);

        $this->assertSame(0, Note::query()->count());
    }

    public function test_a_day_note_can_be_renamed_and_deleted_from_the_list(): void
    {
        $admin = User::factory()->create([
            'name' => 'Admin',
            'surname' => 'Vartotojas',
            'roles' => [UserRole::Admin],
        ]);
        $author = User::factory()->create([
            'name' => 'Gydytoja',
            'surname' => 'Testiene',
            'roles' => [UserRole::Doctor],
        ]);
        $note = Note::query()->create([
            'date' => '2026-11-16',
            'user_id' => $author->id,
            'name' => 'Rasa',
            'surname' => 'Testiene',
            'message' => 'Laisva valanda',
        ]);

        $this->actingAs($admin);

        Livewire::test(Calendar::class)
            ->set('noteDate', '2026-11-16')
            ->mountAction('dayNotes')
            ->assertMountedActionModalSee('Rasa Testiene')
            ->assertMountedActionModalSee('Laisva valanda')
            ->assertMountedActionModalSeeHtml('wire:confirm="Ištrinti pranešimą?"')
            ->assertMountedActionModalSeeHtml('Dukart spustelėkite, kad pakeistumėte')
            ->call('updateNote', $note->id, 'Asta Bandymė', 'Perskambinti rytoj')
            ->assertActionMounted('dayNotes')
            ->assertMountedActionModalSee('Asta Bandymė')
            ->assertMountedActionModalSee('Perskambinti rytoj');

        $note->refresh();
        $this->assertSame('Asta', $note->name);
        $this->assertSame('Bandymė', $note->surname);
        $this->assertSame('Perskambinti rytoj', $note->message);

        $this->assertFalse(
            Livewire::test(Calendar::class)->instance()->updateNote($note->id, ' ', 'tekstas')
        );

        $note->refresh();
        $this->assertSame('Asta', $note->name);
        $this->assertSame('Perskambinti rytoj', $note->message);

        Livewire::test(Calendar::class)
            ->set('noteDate', '2026-11-16')
            ->mountAction('dayNotes')
            ->call('deleteNote', $note->id)
            ->assertActionMounted('dayNotes')
            ->assertMountedActionModalDontSee('Asta Bandymė');

        $this->assertSame(0, Note::query()->count());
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
