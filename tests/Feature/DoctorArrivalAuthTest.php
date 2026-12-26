<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Filament\Pages\UnsignedDocuments;
use App\Models\Customer;
use App\Models\User;
use App\Models\Visit;
use App\Models\VisitType;
use App\Notifications\ConfirmArrivalCode;
use App\Services\Espbi\ArrivalService;
use App\Services\Espbi\CreateVisitArrival;
use App\Services\Espbi\DoctorArrivalAuth;
use App\Services\Espbi\EspbiResponse;
use App\Services\Espbi\PrepareVisitArrival;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use RuntimeException;
use Tests\TestCase;

class DoctorArrivalAuthTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_grant_lasts_until_the_working_window_ends(): void
    {
        $auth = app(DoctorArrivalAuth::class);

        Carbon::setTestNow('2026-12-26 07:30:00');
        $this->assertSame('2026-12-26 08:00:00', $auth->windowEndsAt()->format('Y-m-d H:i:s'));

        Carbon::setTestNow('2026-12-26 08:00:00');
        $this->assertSame('2026-12-26 20:00:00', $auth->windowEndsAt()->format('Y-m-d H:i:s'));

        Carbon::setTestNow('2026-12-26 19:59:00');
        $this->assertSame('2026-12-26 20:00:00', $auth->windowEndsAt()->format('Y-m-d H:i:s'));

        Carbon::setTestNow('2026-12-26 20:00:00');
        $this->assertSame('2026-12-27 08:00:00', $auth->windowEndsAt()->format('Y-m-d H:i:s'));

        Carbon::setTestNow('2026-12-26 21:15:00');
        $this->assertSame('2026-12-27 08:00:00', $auth->windowEndsAt()->format('Y-m-d H:i:s'));
    }

    public function test_the_code_goes_to_the_doctor_and_the_grant_stays_in_this_session(): void
    {
        Notification::fake();
        Carbon::setTestNow('2026-12-26 10:00:00');
        $room = User::factory()->create(['roles' => [UserRole::Room], 'email' => 'kabinetas@appoi.test']);
        $doctor = User::factory()->create([
            'roles' => [UserRole::Doctor],
            'email' => 'gydytojas@appoi.test',
            'name' => 'Rasa',
            'surname' => 'Gydytoja',
        ]);
        $this->actingAs($room);

        $auth = app(DoctorArrivalAuth::class);
        $auth->request($doctor);

        Notification::assertSentTo($doctor, ConfirmArrivalCode::class);
        Notification::assertNotSentTo($room, ConfirmArrivalCode::class);
        $this->assertFalse($auth->confirmed($doctor));

        $code = null;
        Notification::assertSentTo($doctor, ConfirmArrivalCode::class, function (ConfirmArrivalCode $notification) use (&$code): bool {
            $code = $notification->code;

            return $notification->codeExpiryMinutes === 15;
        });

        $auth->confirm($doctor, (string) $code);
        $this->assertTrue($auth->confirmed($doctor));

        session()->forget(DoctorArrivalAuth::SESSION_KEY);
        $this->assertFalse(app(DoctorArrivalAuth::class)->confirmed($doctor));
    }

    public function test_a_grant_ends_when_the_window_ends(): void
    {
        Notification::fake();
        Carbon::setTestNow('2026-12-26 19:00:00');
        $doctor = User::factory()->create(['roles' => [UserRole::Doctor], 'email' => 'langas@appoi.test']);
        $this->actingAs($doctor);

        $auth = app(DoctorArrivalAuth::class);
        $auth->request($doctor);
        $code = $this->sentCode($doctor);
        $auth->confirm($doctor, $code);
        $this->assertTrue($auth->confirmed($doctor));

        Carbon::setTestNow('2026-12-26 20:00:00');
        $this->assertFalse($auth->confirmed($doctor));
    }

    public function test_an_arrival_is_not_sent_before_the_doctor_confirms(): void
    {
        [$admin, $visit] = $this->preparedVisit();
        $this->actingAs($admin);

        $arrival = $this->createMock(ArrivalService::class);
        $arrival->expects($this->never())->method('create');
        $this->app->instance(ArrivalService::class, $arrival);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage(DoctorArrivalAuth::UNCONFIRMED);

        app(CreateVisitArrival::class)->create($visit, CreateVisitArrival::choices($visit), '10000000001');
    }

    public function test_the_queue_sends_a_prepared_arrival_after_the_doctor_code(): void
    {
        Notification::fake();
        Carbon::setTestNow('2026-12-26 11:00:00');
        [$admin, $visit] = $this->preparedVisit();
        $doctor = $visit->doctor;
        $this->actingAs($admin);

        $arrival = $this->createMock(ArrivalService::class);
        $arrival->expects($this->once())
            ->method('create')
            ->with('10000000001', '1152960501', 'planned', 'ambulatory', '', '', '')
            ->willReturn(new EspbiResponse(201, "Location: Encounter/44/_history/1\r\n", ''));
        $this->app->instance(ArrivalService::class, $arrival);

        $row = $visit->replicate();
        $row->id = $visit->id;
        $row->exists = true;
        $row->setAttribute('document', 'arrival');

        $component = Livewire::test(UnsignedDocuments::class)
            ->mountTableAction('send', $row);

        Notification::assertSentTo($doctor, ConfirmArrivalCode::class);
        $code = $this->sentCode($doctor);

        $component
            ->setTableActionData([
                'espbi_personal_code_sign' => '10000000001',
                'arrival_code_'.$doctor->id => $code,
            ])
            ->callMountedTableAction()
            ->assertNotified('Atvykimas nusiųstas.');

        $visit->refresh();
        $this->assertNotNull($visit->espbi_arrived_at);
        $this->assertSame('Encounter/44/_history/1', $visit->espbi_encounter_ref);
        $this->assertNull($visit->arrival_prepared_at);
    }

    private function sentCode(User $doctor): string
    {
        $code = '';
        Notification::assertSentTo($doctor, ConfirmArrivalCode::class, function (ConfirmArrivalCode $notification) use (&$code): bool {
            $code = $notification->code;

            return true;
        });

        return $code;
    }

    /**
     * @return array{0: User, 1: Visit}
     */
    private function preparedVisit(): array
    {
        $admin = User::factory()->create(['roles' => [UserRole::Admin]]);
        $doctor = User::factory()->create([
            'roles' => [UserRole::Doctor],
            'email' => 'siuntimas@appoi.test',
            'espbi_practitioner_id' => '1152960501',
        ]);
        $cabinet = User::factory()->create(['roles' => [UserRole::Room]]);
        $customer = Customer::query()->create([
            'name' => 'Asta',
            'surname' => 'Testiene',
        ]);
        $type = VisitType::query()->create(['name' => 'Atspaudas', 'color' => '#336699', 'default_time' => 30]);
        $visit = Visit::query()->create([
            'author_id' => $admin->id,
            'doctor_id' => $doctor->id,
            'cabinet_id' => $cabinet->id,
            'customer_id' => $customer->id,
            'visit_type_id' => $type->id,
            'visit_starts' => '2026-12-26 11:00:00',
            'visit_ends' => '2026-12-26 11:30:00',
        ]);
        app(PrepareVisitArrival::class)->prepare($visit);
        $visit->refresh()->load('doctor');

        return [$admin, $visit];
    }
}
