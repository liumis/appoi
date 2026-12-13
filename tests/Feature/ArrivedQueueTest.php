<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Filament\Pages\Calendar;
use App\Filament\Pages\Reception;
use App\Livewire\ArrivedQueue;
use App\Models\Customer;
use App\Models\User;
use App\Models\Visit;
use App\Models\VisitType;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Tests\TestCase;

class ArrivedQueueTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_calendar_lists_todays_arrivals_and_accept_needs_a_confirm(): void
    {
        Carbon::setTestNow('2026-12-05 10:00:00');
        $admin = User::factory()->create(['roles' => [UserRole::Admin]]);
        $doctor = User::factory()->create(['name' => 'Gyd', 'surname' => 'Testas', 'roles' => [UserRole::Doctor]]);
        $cabinet = User::factory()->create(['name' => '1.', 'surname' => 'Kabinetas', 'roles' => [UserRole::Room]]);
        $customer = Customer::query()->create(['name' => 'Asta', 'surname' => 'Testienė']);
        $other = Customer::query()->create(['name' => 'Vakar', 'surname' => 'Testas']);
        $type = VisitType::query()->create(['name' => 'Konsultacija', 'color' => '#336699', 'default_time' => 30]);
        $visit = $this->visit($admin, $doctor, $cabinet, $customer, $type, '2026-12-05 09:30:00', '2026-12-05 10:00:00');
        $visit->update(['arrived' => true]);
        $yesterday = $this->visit($admin, $doctor, $cabinet, $other, $type, '2026-12-04 09:30:00', '2026-12-04 10:00:00');
        $yesterday->update(['arrived' => true]);
        $waiting = $this->visit($admin, $doctor, $cabinet, $customer, $type, '2026-12-05 11:00:00', '2026-12-05 11:30:00');

        $this->actingAs($admin);

        Livewire::test(Calendar::class)
            ->assertSee('Atvykę')
            ->assertSee('Asta Testienė')
            ->assertDontSee('Vakar Testas')
            ->assertSeeHtml('wire:poll.5s.visible')
            ->assertSeeHtml('wire:click="$parent.openVisit('.$visit->id.')"')
            ->assertSeeHtml('wire:confirm="Pažymėti, kad pacientas priimtas?"')
            ->assertDontSee('>Atvyko<');

        Livewire::test(ArrivedQueue::class, ['layout' => 'list', 'date' => '2026-12-05'])
            ->assertSee('Asta Testienė')
            ->assertSee('1. Kabinetas')
            ->call('accept', $waiting->id);

        $this->assertFalse($waiting->refresh()->accepted);

        Livewire::test(ArrivedQueue::class, ['layout' => 'list', 'date' => '2026-12-05'])
            ->call('accept', $visit->id)
            ->assertDispatched('calendar-refresh')
            ->assertSee('Priimtas')
            ->assertDontSeeHtml('wire:confirm="Pažymėti, kad pacientas priimtas?"');

        $visit->refresh();
        $this->assertTrue($visit->arrived);
        $this->assertTrue($visit->accepted);

        $events = Livewire::test(Calendar::class)->instance()->events('2026-12-05T00:00:00', '2026-12-06T00:00:00');
        $accepted = collect($events)->firstWhere('id', (string) $visit->id);

        $this->assertTrue($accepted['extendedProps']['accepted']);
        $this->assertTrue($accepted['extendedProps']['arrived']);
    }

    public function test_clearing_arrived_also_clears_accepted(): void
    {
        $admin = User::factory()->create(['roles' => [UserRole::Admin]]);
        $doctor = User::factory()->create(['roles' => [UserRole::Doctor]]);
        $cabinet = User::factory()->create(['roles' => [UserRole::Room]]);
        $customer = Customer::query()->create(['name' => 'Asta', 'surname' => 'Testienė']);
        $type = VisitType::query()->create(['name' => 'Konsultacija', 'color' => '#336699', 'default_time' => 30]);
        $visit = $this->visit($admin, $doctor, $cabinet, $customer, $type, '2026-12-05 09:30:00', '2026-12-05 10:00:00');
        $visit->update(['arrived' => true, 'accepted' => true]);

        $this->actingAs($admin);

        Livewire::test(Calendar::class)->call('toggleArrived', $visit->id);

        $visit->refresh();
        $this->assertFalse($visit->arrived);
        $this->assertFalse($visit->accepted);
    }

    public function test_reception_splits_arrivals_across_the_cabinets(): void
    {
        Carbon::setTestNow('2026-12-05 10:00:00');
        $admin = User::factory()->create(['roles' => [UserRole::Admin]]);
        $doctor = User::factory()->create(['name' => 'Gyd', 'surname' => 'Testas', 'roles' => [UserRole::Doctor]]);
        $first = User::factory()->create(['name' => '1.', 'surname' => 'Kabinetas', 'roles' => [UserRole::Room]]);
        $second = User::factory()->create(['name' => '2.', 'surname' => 'Kabinetas', 'roles' => [UserRole::Room]]);
        $third = User::factory()->create(['name' => '3.', 'surname' => 'Kabinetas', 'roles' => [UserRole::Room]]);
        $customer = Customer::query()->create(['name' => 'Asta', 'surname' => 'Testienė']);
        $type = VisitType::query()->create(['name' => 'Konsultacija', 'color' => '#336699', 'default_time' => 30]);
        $visit = $this->visit($admin, $doctor, $first, $customer, $type, '2026-12-05 09:30:00', '2026-12-05 10:00:00');
        $visit->update(['arrived' => true]);

        $this->actingAs($admin);

        $html = Livewire::test(Reception::class)->html();

        $this->assertStringContainsString('data-cabinet="'.$first->id.'"', $html);
        $this->assertStringContainsString('data-cabinet="'.$second->id.'"', $html);
        $this->assertStringContainsString('data-cabinet="'.$third->id.'"', $html);

        $firstColumn = $this->columnHtml($html, $first->id);
        $secondColumn = $this->columnHtml($html, $second->id);

        $this->assertStringContainsString('Asta Testienė', $firstColumn);
        $this->assertStringContainsString('wire:confirm="Pažymėti, kad pacientas priimtas?"', $firstColumn);
        $this->assertStringNotContainsString('Asta Testienė', $secondColumn);
        $this->assertStringContainsString('Nėra atvykusių', $secondColumn);
    }

    public function test_the_calendar_block_is_hidden_from_doctors_and_shown_to_the_cabinet(): void
    {
        Carbon::setTestNow('2026-12-05 10:00:00');
        $doctor = User::factory()->create(['roles' => [UserRole::Doctor]]);
        $cabinet = User::factory()->create(['name' => '1.', 'surname' => 'Kabinetas', 'roles' => [UserRole::Room]]);
        $customer = Customer::query()->create(['name' => 'Asta', 'surname' => 'Testienė']);
        $type = VisitType::query()->create(['name' => 'Konsultacija', 'color' => '#336699', 'default_time' => 30]);
        $visit = $this->visit($doctor, $doctor, $cabinet, $customer, $type, '2026-12-05 09:00:00', '2026-12-05 09:30:00');
        $visit->update(['arrived' => true]);

        $this->actingAs($doctor);

        Livewire::test(Calendar::class)
            ->assertDontSee('Atvykę')
            ->assertDontSee('Asta Testienė');

        Livewire::test(ArrivedQueue::class, ['date' => '2026-12-05'])
            ->call('accept', $visit->id);

        $this->assertFalse($visit->refresh()->accepted);

        $this->actingAs($cabinet);

        Livewire::test(Calendar::class)
            ->assertSee('Atvykę')
            ->assertSee('Asta Testienė');
    }

    private function columnHtml(string $html, int $cabinetId): string
    {
        $start = strpos($html, 'data-cabinet="'.$cabinetId.'"');
        $this->assertNotFalse($start);
        $next = strpos($html, 'data-cabinet="', $start + 10);

        return substr($html, $start, $next === false ? null : $next - $start);
    }

    private function visit(User $author, User $doctor, User $cabinet, Customer $customer, VisitType $type, string $starts, string $ends): Visit
    {
        return Visit::query()->create([
            'author_id' => $author->id,
            'doctor_id' => $doctor->id,
            'cabinet_id' => $cabinet->id,
            'customer_id' => $customer->id,
            'visit_type_id' => $type->id,
            'visit_starts' => $starts,
            'visit_ends' => $ends,
        ]);
    }
}
