<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Filament\Pages\Calendar;
use App\Filament\Pages\WorkScheduleCalendar;
use App\Filament\Resources\Logs\Pages\ListLogs;
use App\Filament\Resources\Users\Pages\ListUsers;
use App\Filament\Resources\Users\UserResource;
use App\Filament\Resources\Visits\Pages\CreateVisit;
use App\Filament\Resources\Visits\Pages\EditVisit;
use App\Filament\Resources\Visits\Pages\ListVisits;
use App\Models\Customer;
use App\Models\Log;
use App\Models\User;
use App\Models\Visit;
use App\Models\VisitType;
use Filament\Forms\Components\Select;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class DoctorVisibilityTest extends TestCase
{
    use RefreshDatabase;

    public function test_archived_doctors_stay_hidden_until_the_calendar_checkbox_is_checked(): void
    {
        $admin = User::factory()->create(['roles' => [UserRole::Admin]]);
        $active = $this->doctor('Ruta', 'Aktyvi', UserStatus::Active);
        $disabled = $this->doctor('Ruta', 'Isjungta', UserStatus::Disabled);
        $archived = $this->doctor('Ruta', 'Archyvuota', UserStatus::Archived);

        $this->actingAs($admin);

        Livewire::test(Calendar::class)
            ->assertSet('filters.show_archived_doctors', false)
            ->assertSee('Rodyti archyvuotus')
            ->assertSee($active->displayName())
            ->assertSee($disabled->displayName())
            ->assertDontSee($archived->displayName())
            ->set('filters.show_archived_doctors', true)
            ->assertSee($archived->displayName())
            ->set('filters.doctor_id', [$disabled->id, $archived->id])
            ->set('filters.show_archived_doctors', false)
            ->assertSet('filters.doctor_id', [$disabled->id])
            ->assertSee($disabled->displayName())
            ->assertDontSee($archived->displayName());
    }

    public function test_visit_list_hides_archived_doctors_until_the_checkbox_is_checked(): void
    {
        $admin = User::factory()->create(['roles' => [UserRole::Admin]]);
        $disabled = $this->doctor('Ruta', 'Isjungta', UserStatus::Disabled);
        $archived = $this->doctor('Ruta', 'Archyvuota', UserStatus::Archived);

        $this->actingAs($admin);

        Livewire::test(ListVisits::class)
            ->assertSee('Rodyti archyvuotus')
            ->assertSee($disabled->displayName())
            ->assertDontSee($archived->displayName())
            ->set('tableFilters.doctor_id.show_archived', true)
            ->assertSee($archived->displayName());
    }

    public function test_new_visit_offers_archived_doctors_only_for_a_past_date(): void
    {
        $admin = User::factory()->create(['roles' => [UserRole::Admin]]);
        $disabled = $this->doctor('Ruta', 'Isjungta', UserStatus::Disabled);
        $archived = $this->doctor('Ruta', 'Archyvuota', UserStatus::Archived);
        $cabinet = User::factory()->create(['roles' => [UserRole::Room]]);
        $customer = Customer::query()->create(['name' => 'Simonas', 'surname' => 'Stankaitis']);
        $type = VisitType::query()->create(['name' => 'Plombavimas', 'color' => '#336699', 'default_time' => 30]);

        $this->actingAs($admin);

        $futureStart = now()->addDays(14)->setTime(10, 0);

        $future = Livewire::test(Calendar::class)
            ->mountAction('createVisit', [
                'start' => $futureStart->format('Y-m-d\TH:i:s'),
                'end' => $futureStart->copy()->addMinutes(30)->format('Y-m-d\TH:i:s'),
            ]);

        $futureOptions = $this->doctorOptions($future->instance(), 'mountedActionSchema0');

        $this->assertArrayHasKey($disabled->id, $futureOptions);
        $this->assertArrayNotHasKey($archived->id, $futureOptions);

        $past = Livewire::test(Calendar::class)
            ->mountAction('createVisit', [
                'start' => '2026-10-01T10:00:00',
                'end' => '2026-10-01T10:30:00',
            ]);

        $pastOptions = $this->doctorOptions($past->instance(), 'mountedActionSchema0');

        $this->assertArrayHasKey($archived->id, $pastOptions);

        $create = Livewire::test(CreateVisit::class);
        $createOptions = $this->doctorOptions($create->instance(), 'form');

        $this->assertArrayHasKey($disabled->id, $createOptions);
        $this->assertArrayNotHasKey($archived->id, $createOptions);

        $create->fillForm([
            'cabinet_id' => $cabinet->id,
            'doctor_id' => $disabled->id,
            'customer_id' => $customer->id,
            'visit_type_id' => $type->id,
            'visit_starts' => '2020-01-02 09:00:00',
            'visit_ends' => '2020-01-02 09:30:00',
        ]);

        $pastCreateOptions = $this->doctorOptions($create->instance(), 'form');

        $this->assertArrayHasKey($archived->id, $pastCreateOptions);
    }

    public function test_editing_a_future_visit_keeps_its_archived_doctor(): void
    {
        $admin = User::factory()->create(['roles' => [UserRole::Admin]]);
        $archived = $this->doctor('Ruta', 'Archyvuota', UserStatus::Archived);
        $other = $this->doctor('Kita', 'Archyvuota', UserStatus::Archived);
        $cabinet = User::factory()->create(['roles' => [UserRole::Room]]);
        $customer = Customer::query()->create(['name' => 'Simonas', 'surname' => 'Stankaitis']);
        $type = VisitType::query()->create(['name' => 'Plombavimas', 'color' => '#336699', 'default_time' => 30]);

        $visit = Visit::query()->create([
            'author_id' => $admin->id,
            'doctor_id' => $archived->id,
            'cabinet_id' => $cabinet->id,
            'customer_id' => $customer->id,
            'visit_type_id' => $type->id,
            'visit_starts' => now()->addDays(14)->setTime(10, 0)->format('Y-m-d H:i:s'),
            'visit_ends' => now()->addDays(14)->setTime(10, 30)->format('Y-m-d H:i:s'),
        ]);

        $this->actingAs($admin);

        $calendar = Livewire::test(Calendar::class)
            ->mountAction('editVisit', ['visit' => $visit->id]);
        $options = $this->doctorOptions($calendar->instance(), 'mountedActionSchema0');

        $this->assertArrayHasKey($archived->id, $options);
        $this->assertArrayNotHasKey($other->id, $options);

        $edit = Livewire::test(EditVisit::class, ['record' => $visit->id]);
        $editOptions = $this->doctorOptions($edit->instance(), 'form');

        $this->assertArrayHasKey($archived->id, $editOptions);
        $this->assertArrayNotHasKey($other->id, $editOptions);
    }

    public function test_other_roles_do_not_see_administrator_accounts(): void
    {
        $admin = User::factory()->create([
            'name' => 'Admin',
            'surname' => 'Paskyra',
            'username' => 'adminhidden',
            'roles' => [UserRole::Admin, UserRole::Doctor],
        ]);
        $manager = User::factory()->create([
            'name' => 'Vada',
            'surname' => 'Vadove',
            'username' => 'vadovas',
            'roles' => [UserRole::Manager],
        ]);
        $doctor = $this->doctor('Ruta', 'Aktyvi', UserStatus::Active);

        Log::query()->create([
            'user_id' => $admin->id,
            'username' => 'adminhidden',
            'action' => 'login',
            'success' => true,
            'ip' => '203.0.113.10',
        ]);

        $this->actingAs($manager);

        $hidden = User::doctorChoices(true);
        $this->assertArrayNotHasKey($admin->id, $hidden);
        $this->assertArrayHasKey($doctor->id, $hidden);

        Livewire::test(Calendar::class)
            ->assertSee($doctor->displayName())
            ->assertDontSee('Admin Paskyra')
            ->assertDontSee('adminhidden');

        Livewire::test(ListUsers::class)
            ->assertSee('vadovas')
            ->assertDontSee('adminhidden')
            ->assertDontSee('Administratorius');

        $this->get(UserResource::getUrl('edit', ['record' => $admin]))->assertNotFound();
        $this->get(WorkScheduleCalendar::getUrl([
            'doctor' => $admin->id,
            'type' => 'work',
        ]))->assertNotFound();

        Livewire::test(ListLogs::class)->assertDontSee('adminhidden');

        $this->actingAs($admin);

        $visible = User::doctorChoices(true);
        $this->assertArrayNotHasKey($admin->id, $visible);
        $this->assertNull($admin->listedName());

        Livewire::test(Calendar::class)
            ->assertDontSee('Admin Paskyra')
            ->assertDontSee('adminhidden');
        Livewire::test(ListLogs::class)->assertDontSee('adminhidden');

        // Administratorius kitus administratorius mato tik vartotojų sąraše.
        Livewire::test(ListUsers::class)
            ->assertSee('adminhidden')
            ->assertSee('Administratorius');
        $this->get(UserResource::getUrl('edit', ['record' => $admin]))->assertOk();
        $this->assertArrayHasKey(UserRole::Admin->value, UserResource::roleOptions());

        $this->actingAs($manager);
        $this->assertArrayNotHasKey(UserRole::Admin->value, UserResource::roleOptions());
    }

    private function doctor(string $name, string $surname, UserStatus $status): User
    {
        return User::factory()->create([
            'name' => $name,
            'surname' => $surname,
            'status' => $status,
            'roles' => [UserRole::Doctor],
        ]);
    }

    /**
     * @return array<int|string, string>
     */
    private function doctorOptions(object $page, string $schema): array
    {
        $select = $page->getSchema($schema)?->getComponent(
            fn (mixed $component): bool => $component instanceof Select && str_ends_with((string) $component->getStatePath(), 'doctor_id'),
        );

        $this->assertInstanceOf(Select::class, $select);

        return $select->getOptions();
    }
}
