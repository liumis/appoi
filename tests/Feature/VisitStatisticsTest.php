<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Filament\Pages\VisitStatistics;
use App\Models\Customer;
use App\Models\User;
use App\Models\Visit;
use App\Models\VisitType;
use App\Services\VisitStatistics as VisitStatisticsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class VisitStatisticsTest extends TestCase
{
    use RefreshDatabase;

    public function test_chart_counts_visits_in_the_selected_range_by_doctor(): void
    {
        $doctor = User::factory()->create(['name' => 'Agnė', 'surname' => 'Markevičienė', 'roles' => [UserRole::Doctor]]);
        $other = User::factory()->create(['name' => 'Daiva', 'surname' => 'Sabaliauskienė', 'roles' => [UserRole::Doctor]]);
        $cabinet = User::factory()->create(['name' => '1.', 'surname' => 'Kabinetas', 'roles' => [UserRole::Room]]);
        $patient = Customer::query()->create(['name' => 'Simonas', 'surname' => 'Stankaitis']);
        $type = VisitType::query()->create(['name' => 'Konsultacija', 'color' => '#3a87ad', 'default_time' => 30]);
        $otherType = VisitType::query()->create(['name' => 'Plombavimas', 'color' => '#bd2f97', 'default_time' => 60]);

        $this->visit($doctor, $cabinet, $patient, $type, '2026-11-02 09:00:00', '2026-11-02 10:00:00');
        $this->visit($doctor, $cabinet, $patient, $otherType, '2026-11-20 09:00:00', '2026-11-20 10:30:00');
        $this->visit($other, $cabinet, $patient, $type, '2026-11-10 09:00:00', '2026-11-10 10:00:00');
        $this->visit($doctor, $cabinet, $patient, $type, '2026-10-31 09:00:00', '2026-10-31 10:00:00');

        $chart = app(VisitStatisticsService::class)->chart([
            'date_from' => '2026-11-01',
            'date_until' => '2026-11-20',
            'group_by' => 'doctor',
            'measure' => 'count',
        ]);

        $this->assertSame(['Agnė Markevičienė', 'Daiva Sabaliauskienė'], $chart['labels']);
        $this->assertSame([2, 1], $chart['values']);
        $this->assertSame('Vizitų kiekis pagal daktarą laikotarpyje: 2026-11-01 - 2026-11-20', $chart['label']);

        $byType = app(VisitStatisticsService::class)->chart([
            'date_from' => '2026-11-01',
            'date_until' => '2026-11-20',
            'group_by' => 'type',
            'measure' => 'count',
            'visit_type_ids' => [$type->id],
        ]);

        $this->assertSame(['Konsultacija'], $byType['labels']);
        $this->assertSame([2], $byType['values']);

        $hours = app(VisitStatisticsService::class)->chart([
            'date_from' => '2026-11-01',
            'date_until' => '2026-11-20',
            'group_by' => 'doctor',
            'measure' => 'duration',
            'doctor_ids' => [$doctor->id],
        ]);

        $this->assertSame(['Agnė Markevičienė'], $hours['labels']);
        $this->assertSame([2.5], $hours['values']);
        $this->assertSame('Vizitų trukmė valandomis pagal gydytoją', $hours['label']);

        $byTypeHours = app(VisitStatisticsService::class)->hoursByType([
            'date_from' => '2026-11-01',
            'date_until' => '2026-11-20',
            'doctor_ids' => [$doctor->id],
            'visit_type_ids' => [$type->id],
        ]);

        $this->assertSame(['Konsultacija'], $byTypeHours['labels']);
        $this->assertSame([1.0], $byTypeHours['values']);
        $this->assertSame(
            'Dirbtos valandos pagal vizito tipą · Agnė Markevičienė · iš viso 1 val. (2026-11-01 – 2026-11-20)',
            $byTypeHours['label'],
        );

        $this->assertNull(app(VisitStatisticsService::class)->chart([
            'date_from' => '2026-01-01',
            'date_until' => '2026-01-02',
            'group_by' => 'cabinet',
            'measure' => 'count',
        ]));
    }

    public function test_statistics_page_shows_the_chart_or_an_empty_message(): void
    {
        $admin = User::factory()->create(['roles' => [UserRole::Admin]]);
        $this->actingAs($admin);

        Livewire::test(VisitStatistics::class)
            ->fillForm([
                'date_from' => '2026-01-01',
                'date_until' => '2026-01-02',
            ])
            ->call('generate')
            ->assertSet('report', null)
            ->assertSet('emptyMessage', 'Duomenų nerasta!');
    }

    public function test_dashboard_slices_one_doctor_by_day_and_type(): void
    {
        $doctor = User::factory()->create(['name' => 'Agnė', 'surname' => 'Markevičienė', 'roles' => [UserRole::Doctor]]);
        $other = User::factory()->create(['name' => 'Daiva', 'surname' => 'Sabaliauskienė', 'roles' => [UserRole::Doctor]]);
        $cabinet = User::factory()->create(['name' => '1.', 'surname' => 'Kabinetas', 'roles' => [UserRole::Room]]);
        $patient = Customer::query()->create(['name' => 'Simonas', 'surname' => 'Stankaitis']);
        $type = VisitType::query()->create(['name' => 'Konsultacija', 'color' => '#3a87ad', 'default_time' => 30]);
        $otherType = VisitType::query()->create(['name' => 'Plombavimas', 'color' => '#bd2f97', 'default_time' => 60]);

        $this->visit($doctor, $cabinet, $patient, $type, '2026-11-02 09:00:00', '2026-11-02 10:00:00');
        $this->visit($doctor, $cabinet, $patient, $otherType, '2026-11-20 09:00:00', '2026-11-20 10:30:00');
        $this->visit($other, $cabinet, $patient, $type, '2026-11-10 09:00:00', '2026-11-10 10:00:00');
        $this->visit($doctor, $cabinet, $patient, $type, '2026-10-31 09:00:00', '2026-10-31 10:00:00');

        $report = app(VisitStatisticsService::class)->dashboard([
            'date_from' => '2026-11-01',
            'date_until' => '2026-11-20',
            'doctor_ids' => [$doctor->id],
        ]);

        $this->assertSame('Agnė Markevičienė · 2026-11-01 – 2026-11-20', $report['title']);
        $this->assertSame(2, $report['summary']['count']);
        $this->assertSame(2.5, $report['summary']['hours']);
        $this->assertSame(2, $report['summary']['days']);
        $this->assertSame(1.3, $report['summary']['average']);
        $this->assertSame(['11-02', '11-20'], $report['days']['labels']);
        $this->assertSame([1, 1], $report['days']['counts']);
        $this->assertSame([
            ['date' => '2026-11-02', 'count' => 1, 'hours' => 1.0, 'hours_label' => '1'],
            ['date' => '2026-11-20', 'count' => 1, 'hours' => 1.5, 'hours_label' => '1,5'],
        ], $report['days']['rows']);
        $this->assertSame('Plombavimas', $report['types'][0]['name']);
        $this->assertSame(1.5, $report['types'][0]['hours']);
        $this->assertSame('#bd2f97', $report['types'][0]['color']);
        $this->assertSame([], $report['doctors']);

        $filtered = app(VisitStatisticsService::class)->dashboard([
            'date_from' => '2026-11-01',
            'date_until' => '2026-11-20',
            'doctor_ids' => [$doctor->id],
            'visit_type_ids' => [$type->id],
        ]);

        $this->assertSame(1, $filtered['summary']['count']);
        $this->assertSame(['Konsultacija'], array_column($filtered['types'], 'name'));

        $compared = app(VisitStatisticsService::class)->dashboard([
            'date_from' => '2026-11-01',
            'date_until' => '2026-11-20',
        ]);

        $this->assertSame(['Agnė Markevičienė', 'Daiva Sabaliauskienė'], array_column($compared['doctors'], 'name'));
        $this->assertSame([2.5, 1.0], array_column($compared['doctors'], 'hours'));
    }

    public function test_the_doctor_filter_hides_archived_doctors_until_asked(): void
    {
        $admin = User::factory()->create(['roles' => [UserRole::Admin]]);
        User::factory()->create([
            'name' => 'Agnė',
            'surname' => 'Markevičienė',
            'roles' => [UserRole::Doctor],
            'status' => UserStatus::Active,
        ]);
        $disabled = User::factory()->create([
            'name' => 'Ruta',
            'surname' => 'Isjungta',
            'roles' => [UserRole::Doctor],
            'status' => UserStatus::Disabled,
        ]);
        $archived = User::factory()->create([
            'name' => 'Ruta',
            'surname' => 'Archyvuota',
            'roles' => [UserRole::Doctor],
            'status' => UserStatus::Archived,
        ]);
        $this->actingAs($admin);

        Livewire::test(VisitStatistics::class)
            ->assertSet('data.show_archived_doctors', false)
            ->assertSee('Rodyti archyvuotus')
            ->assertSee('Markevi')
            ->assertSee('Isjungta')
            ->assertDontSee('Archyvuota')
            ->set('data.show_archived_doctors', true)
            ->assertSee('Archyvuota')
            ->set('data.doctor_ids', [$disabled->id, $archived->id])
            ->set('data.show_archived_doctors', false)
            ->assertSet('data.doctor_ids', [(string) $disabled->id])
            ->assertSee($disabled->displayName())
            ->assertDontSee($archived->displayName());
    }

    public function test_non_functional_visits_stay_out_until_the_checkbox_is_on(): void
    {
        $admin = User::factory()->create(['roles' => [UserRole::Admin]]);
        $doctor = User::factory()->create(['name' => 'Agnė', 'surname' => 'Markevičienė', 'roles' => [UserRole::Doctor]]);
        $cabinet = User::factory()->create(['roles' => [UserRole::Room]]);
        $patient = Customer::query()->create(['name' => 'Simonas', 'surname' => 'Stankaitis']);
        $type = VisitType::query()->create(['name' => 'Konsultacija', 'color' => '#3a87ad', 'default_time' => 30]);
        $lunch = VisitType::query()->create([
            'name' => 'Pietūs',
            'color' => '#888888',
            'default_time' => 30,
            'non_functional' => true,
        ]);
        $this->visit($doctor, $cabinet, $patient, $type, '2026-11-02 09:00:00', '2026-11-02 10:00:00');
        $this->visit($doctor, $cabinet, $patient, $lunch, '2026-11-02 13:00:00', '2026-11-02 13:30:00');
        $this->visit($doctor, $cabinet, $patient, $lunch, '2026-11-03 13:00:00', '2026-11-03 14:00:00');
        $this->actingAs($admin);

        $hidden = app(VisitStatisticsService::class)->dashboard([
            'date_from' => '2026-11-01',
            'date_until' => '2026-11-20',
            'doctor_ids' => [$doctor->id],
        ]);

        $this->assertSame(1, $hidden['summary']['count']);
        $this->assertSame(1.0, $hidden['summary']['hours']);
        $this->assertSame(1, $hidden['summary']['days']);
        $this->assertSame(['11-02'], $hidden['days']['labels']);
        $this->assertSame(['Konsultacija'], array_column($hidden['types'], 'name'));

        $shown = app(VisitStatisticsService::class)->dashboard([
            'date_from' => '2026-11-01',
            'date_until' => '2026-11-20',
            'doctor_ids' => [$doctor->id],
            'show_non_functional' => true,
        ]);

        $this->assertSame(3, $shown['summary']['count']);
        $this->assertSame(2.5, $shown['summary']['hours']);
        $this->assertSame(2, $shown['summary']['days']);
        $this->assertSame(['11-02', '11-03'], $shown['days']['labels']);
        $this->assertEqualsCanonicalizing(['Konsultacija', 'Pietūs'], array_column($shown['types'], 'name'));

        Livewire::test(VisitStatistics::class)
            ->assertSet('data.show_non_functional', false)
            ->assertSee('Rodyti nefunkcinius vizitus')
            ->set('data.show_non_functional', true)
            ->set('data.visit_type_ids', [$lunch->id])
            ->set('data.show_non_functional', false)
            ->assertSet('data.visit_type_ids', []);
    }

    public function test_generating_adds_worked_hours_grouped_by_visit_type(): void
    {
        $admin = User::factory()->create(['roles' => [UserRole::Admin]]);
        $doctor = User::factory()->create(['name' => 'Agnė', 'surname' => 'Markevičienė', 'roles' => [UserRole::Doctor]]);
        $cabinet = User::factory()->create(['roles' => [UserRole::Room]]);
        $patient = Customer::query()->create(['name' => 'Simonas', 'surname' => 'Stankaitis']);
        $type = VisitType::query()->create(['name' => 'Konsultacija', 'color' => '#3a87ad', 'default_time' => 30]);
        $this->visit($doctor, $cabinet, $patient, $type, '2026-11-02 09:00:00', '2026-11-02 10:30:00');
        $this->actingAs($admin);

        Livewire::test(VisitStatistics::class)
            ->fillForm([
                'date_from' => '2026-11-01',
                'date_until' => '2026-11-30',
                'doctor_ids' => [$doctor->id],
            ])
            ->call('generate')
            ->assertSet('report.summary.count', 1)
            ->assertSet('report.summary.hours', 1.5)
            ->assertSet('report.days.rows.0.date', '2026-11-02')
            ->assertSet('report.types.0.name', 'Konsultacija')
            ->assertSet('report.doctors', [])
            ->assertSee('Dienos')
            ->assertSee('Tipai')
            ->assertDontSee('Palyginimas')
            ->assertSet('emptyMessage', null);
    }

    private function visit(User $doctor, User $cabinet, Customer $customer, VisitType $type, string $start, string $end): void
    {
        Visit::query()->create([
            'author_id' => $doctor->id,
            'doctor_id' => $doctor->id,
            'cabinet_id' => $cabinet->id,
            'customer_id' => $customer->id,
            'visit_type_id' => $type->id,
            'visit_starts' => $start,
            'visit_ends' => $end,
        ]);
    }
}
