<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Filament\Forms\DentalCertificate;
use App\Filament\Resources\Visits\Pages\EditVisit;
use App\Models\Customer;
use App\Models\User;
use App\Models\Visit;
use App\Models\VisitType;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Tests\TestCase;

class DentalCertificateTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_certificate_is_saved_on_the_visit_and_expires_sooner_when_there_is_caries(): void
    {
        Carbon::setTestNow('2026-11-22 12:00:00');
        $admin = User::factory()->create(['roles' => [UserRole::Admin]]);
        $visit = $this->visit($admin);

        $this->actingAs($admin);

        Livewire::test(EditVisit::class, ['record' => $visit->id])
            ->assertSeeInOrder(['Priminimas', 'Dantų patikra'])
            ->assertSee('data-dental', false)
            ->assertSee('aria-label="Galioja iki"', false)
            ->assertDontSee('Bus paskaičiuota')
            ->assertDontSee('Jei paliksite tuščią')
            ->assertSchemaStateSet(['dental_issued_on' => '2026-11-22'])
            ->fillForm([
                'dental_issued_on' => '2026-11-22',
                'dental_primary_status' => DentalCertificate::ABSENT,
                'dental_permanent_status' => DentalCertificate::PRESENT,
                'dental_permanent_k' => 2,
                'dental_permanent_p' => 1,
                'dental_permanent_i' => 0,
                'dental_bite' => 'teeth',
            ])
            ->assertSee('2027-05-22')
            ->assertSee('6 mėn., nes yra ėduonies')
            ->call('save')
            ->assertHasNoFormErrors();

        $visit->refresh();

        $this->assertSame('2026-11-22', $visit->dental_issued_on?->toDateString());
        $this->assertNull($visit->dental_primary_k);
        $this->assertSame(2, $visit->dental_permanent_k);
        $this->assertSame(0, $visit->dental_permanent_i);
        $this->assertSame('teeth', $visit->dental_bite);
        $this->assertSame(
            ['date' => '2027-05-22', 'months' => 6],
            DentalCertificate::expires('2026-11-22', 'absent', null, 'present', 2),
        );
        $this->assertSame(
            ['date' => '2027-11-22', 'months' => 12],
            DentalCertificate::expires('2026-11-22', 'present', 0, 'absent', null),
        );
    }

    public function test_an_untouched_certificate_is_not_dated(): void
    {
        $admin = User::factory()->create(['roles' => [UserRole::Admin]]);
        $visit = $this->visit($admin, ['comment' => 'Pastaba']);

        $this->actingAs($admin);

        Livewire::test(EditVisit::class, ['record' => $visit->id])
            ->fillForm(['comment' => 'Atnaujinta pastaba'])
            ->call('save')
            ->assertHasNoFormErrors();

        $visit->refresh();

        $this->assertSame('Atnaujinta pastaba', $visit->comment);
        $this->assertNull($visit->dental_issued_on);
        $this->assertNull($visit->dental_bite);
    }

    public function test_the_dental_tab_is_shown_through_the_age_of_19(): void
    {
        $admin = User::factory()->create(['roles' => [UserRole::Admin]]);
        $this->actingAs($admin);

        Livewire::test(EditVisit::class, ['record' => $this->visit($admin, birthdate: '2006-11-23')->id])
            ->assertSee('Dantų patikra');

        Livewire::test(EditVisit::class, ['record' => $this->visit($admin, birthdate: '2007-11-22')->id])
            ->assertSee('Dantų patikra');

        Livewire::test(EditVisit::class, ['record' => $this->visit($admin, birthdate: '2006-11-22')->id])
            ->assertDontSee('Dantų patikra');

        Livewire::test(EditVisit::class, ['record' => $this->visit($admin, birthdate: '1996-10-24')->id])
            ->assertDontSee('Dantų patikra');

        Livewire::test(EditVisit::class, ['record' => $this->visit($admin, birthdate: null)->id])
            ->assertDontSee('Dantų patikra');
    }

    private function visit(User $admin, array $extra = [], ?string $birthdate = '2010-01-01'): Visit
    {
        $doctor = User::factory()->create(['roles' => [UserRole::Doctor]]);
        $cabinet = User::factory()->create(['roles' => [UserRole::Room]]);
        $customer = Customer::query()->create([
            'name' => 'Asta',
            'surname' => 'Testiene',
            'birthdate' => $birthdate,
        ]);
        $type = VisitType::query()->create(['name' => 'Patikra', 'color' => '#336699', 'default_time' => 30]);

        return Visit::query()->create([
            'author_id' => $admin->id,
            'cabinet_id' => $cabinet->id,
            'doctor_id' => $doctor->id,
            'customer_id' => $customer->id,
            'visit_type_id' => $type->id,
            'visit_starts' => '2026-11-22 09:00:00',
            'visit_ends' => '2026-11-22 09:30:00',
            ...$extra,
        ]);
    }
}
