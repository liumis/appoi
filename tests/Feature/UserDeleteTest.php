<?php

namespace Tests\Feature;

use App\Enums\ScheduleType;
use App\Enums\UserRole;
use App\Filament\Resources\Customers\Pages\ListCustomers;
use App\Filament\Resources\Users\Pages\ListUsers;
use App\Filament\Resources\Visits\Pages\ListVisits;
use App\Models\Customer;
use App\Models\Log;
use App\Models\Note;
use App\Models\User;
use App\Models\Visit;
use App\Models\VisitType;
use App\Models\WorkSchedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Tests\TestCase;

class UserDeleteTest extends TestCase
{
    use RefreshDatabase;

    public function test_deleting_a_user_hides_the_row_and_keeps_related_records(): void
    {
        $user = User::factory()->create(['roles' => [UserRole::Doctor]]);
        $cabinet = User::factory()->create(['roles' => [UserRole::Room]]);
        $customer = Customer::query()->create(['name' => 'Simonas', 'surname' => 'Stankaitis']);
        $type = VisitType::query()->create(['name' => 'Konsultacija', 'color' => '#3a87ad', 'default_time' => 30]);

        $visit = Visit::query()->create([
            'author_id' => $user->id,
            'doctor_id' => $user->id,
            'cabinet_id' => $cabinet->id,
            'customer_id' => $customer->id,
            'visit_type_id' => $type->id,
            'visit_starts' => '2026-11-20 09:00:00',
            'visit_ends' => '2026-11-20 09:30:00',
        ]);

        $schedule = new WorkSchedule(['user_id' => $user->id, 'type' => ScheduleType::Work]);
        $schedule->place(Carbon::parse('2026-11-20 08:00:00'), Carbon::parse('2026-11-20 16:00:00'));
        $schedule->save();

        $note = Note::query()->create([
            'date' => '2026-11-20',
            'user_id' => $user->id,
            'message' => 'Laisva po pietų',
        ]);

        Log::query()->create([
            'user_id' => $user->id,
            'username' => $user->email,
            'action' => Log::ACTION_LOGIN,
            'success' => true,
            'ip' => '127.0.0.1',
        ]);

        $user->delete();

        $visit->refresh();
        $note->refresh();

        $this->assertNull(User::query()->find($user->id));
        $this->assertNotNull(User::withTrashed()->find($user->id)?->deleted_at);
        $this->assertSame($user->id, $visit->author_id);
        $this->assertSame($user->id, $visit->doctor_id);
        $this->assertSame($cabinet->id, $visit->cabinet_id);
        $this->assertSame($user->displayName(), $visit->doctor?->displayName());
        $this->assertNotNull(WorkSchedule::query()->find($schedule->id));
        $this->assertSame($user->id, $note->user_id);
        $this->assertSame('Laisva po pietų', $note->message);
        $this->assertSame($user->id, Log::query()->first()->user_id);

        $user->restore();

        $this->assertNotNull(User::query()->find($user->id));
    }

    public function test_customer_and_visit_deletes_can_be_restored(): void
    {
        $doctor = User::factory()->create(['roles' => [UserRole::Doctor]]);
        $customer = Customer::query()->create(['name' => 'Agnė', 'surname' => 'Markevičienė']);
        $type = VisitType::query()->create(['name' => 'Konsultacija', 'color' => '#3a87ad', 'default_time' => 30]);
        $visit = Visit::query()->create([
            'author_id' => $doctor->id,
            'doctor_id' => $doctor->id,
            'cabinet_id' => $doctor->id,
            'customer_id' => $customer->id,
            'visit_type_id' => $type->id,
            'visit_starts' => '2026-11-20 09:00:00',
            'visit_ends' => '2026-11-20 09:30:00',
        ]);

        $customer->delete();
        $visit->delete();

        $this->assertNull(Customer::query()->find($customer->id));
        $this->assertNull(Visit::query()->find($visit->id));
        $this->assertNotNull(Customer::withTrashed()->find($customer->id)?->deleted_at);
        $this->assertNotNull(Visit::withTrashed()->find($visit->id)?->deleted_at);
        $this->assertSame('Agnė Markevičienė', $visit->customer?->displayName());

        $customer->restore();
        $visit->restore();

        $this->assertNotNull(Customer::query()->find($customer->id));
        $this->assertNotNull(Visit::query()->find($visit->id));
    }

    public function test_list_delete_actions_hide_the_row_without_removing_it(): void
    {
        $admin = User::factory()->create();
        $doctor = User::factory()->create(['roles' => [UserRole::Doctor]]);
        $customer = Customer::query()->create(['name' => 'Soft', 'surname' => 'Check']);
        $type = VisitType::query()->create(['name' => 'Konsultacija', 'color' => '#3a87ad', 'default_time' => 30]);
        $visit = Visit::query()->create([
            'author_id' => $admin->id,
            'doctor_id' => $doctor->id,
            'cabinet_id' => $doctor->id,
            'customer_id' => $customer->id,
            'visit_type_id' => $type->id,
            'visit_starts' => '2026-11-21 09:00:00',
            'visit_ends' => '2026-11-21 09:30:00',
        ]);

        $this->actingAs($admin);

        Livewire::test(ListCustomers::class)->callTableAction('delete', $customer);
        Livewire::test(ListVisits::class)->callTableAction('delete', $visit);
        Livewire::test(ListUsers::class)->callTableAction('delete', $doctor);

        $this->assertNotNull(Customer::withTrashed()->find($customer->id)?->deleted_at);
        $this->assertNotNull(Visit::withTrashed()->find($visit->id)?->deleted_at);
        $this->assertNotNull(User::withTrashed()->find($doctor->id)?->deleted_at);
        $this->assertNull(Customer::query()->find($customer->id));
        $this->assertNull(Visit::query()->find($visit->id));
        $this->assertNull(User::query()->find($doctor->id));
    }

    public function test_signed_in_user_cannot_delete_themselves(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user);

        $this->assertFalse($user->delete());
        $this->assertNotNull(User::query()->find($user->id));
        $this->assertNull($user->fresh()->deleted_at);
    }
}
