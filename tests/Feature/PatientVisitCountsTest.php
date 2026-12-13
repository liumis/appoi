<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Filament\Resources\Customers\Pages\ListCustomers;
use App\Filament\Resources\Visits\Pages\ListVisits;
use App\Models\Customer;
use App\Models\User;
use App\Models\Visit;
use App\Models\VisitType;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class PatientVisitCountsTest extends TestCase
{
    use RefreshDatabase;

    public function test_each_patient_links_to_their_past_and_future_visits(): void
    {
        $admin = User::factory()->create(['roles' => [UserRole::Admin]]);
        $doctor = User::factory()->create(['roles' => [UserRole::Doctor]]);
        $cabinet = User::factory()->create(['roles' => [UserRole::Room]]);
        $patient = Customer::query()->create(['name' => 'Simonas', 'surname' => 'Stankaitis']);
        $other = Customer::query()->create(['name' => 'Jonas', 'surname' => 'Jonaitis']);
        $type = VisitType::query()->create(['name' => 'Plombavimas', 'color' => '#bd2f97', 'default_time' => 30]);

        $past = $this->visit($admin, $doctor, $cabinet, $patient, $type, now()->subHour(), now()->subHour()->addMinutes(30));
        $future = $this->visit($admin, $doctor, $cabinet, $patient, $type, now()->addHour(), now()->addHour()->addMinutes(30));
        $otherPast = $this->visit($admin, $doctor, $cabinet, $other, $type, now()->subDay(), now()->subDay()->addMinutes(30));

        $this->actingAs($admin);

        $list = Livewire::test(ListCustomers::class)
            ->assertCanSeeTableRecords([$patient, $other]);

        $patient->refresh();
        $html = $list->html();

        $this->assertStringContainsString('filters%5Bcustomer_id%5D%5Bvalue%5D='.$patient->id, $html);
        $this->assertStringContainsString('filters%5Bvisit_date%5D%5Bscope%5D=past', $html);
        $this->assertStringContainsString('filters%5Bvisit_date%5D%5Bscope%5D=future', $html);

        Livewire::withQueryParams([
            'filters' => [
                'customer_id' => ['value' => $patient->id],
                'visit_date' => ['scope' => 'past'],
            ],
        ])->test(ListVisits::class)
            ->assertCanSeeTableRecords([$past])
            ->assertCanNotSeeTableRecords([$future, $otherPast]);

        Livewire::withQueryParams([
            'filters' => [
                'customer_id' => ['value' => $patient->id],
                'visit_date' => ['scope' => 'future'],
            ],
        ])->test(ListVisits::class)
            ->assertCanSeeTableRecords([$future])
            ->assertCanNotSeeTableRecords([$past, $otherPast]);
    }

    private function visit(User $author, User $doctor, User $cabinet, Customer $customer, VisitType $type, mixed $start, mixed $end): Visit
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
