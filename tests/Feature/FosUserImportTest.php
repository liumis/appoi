<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\Log;
use App\Models\User;
use App\Services\FosUserImporter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class FosUserImportTest extends TestCase
{
    use RefreshDatabase;

    public function test_fos_users_are_mapped_onto_existing_fields(): void
    {
        User::factory()->create([
            'username' => 'admin',
            'email' => 'admin@appoi.test',
        ]);

        $password = Hash::make('slaptas');

        $result = app(FosUserImporter::class)->importMany([
            [
                'username' => 'admin',
                'email' => 'Aivaras@example.test',
                'email_canonical' => 'aivaras@example.test',
                'enabled' => 1,
                'is_delete' => 1,
                'first_name' => 'Aivaras',
                'last_name' => 'Programuotojas',
                'phone' => '+37061110842',
                'position' => 'Programuotojas',
                'roles' => 'a:1:{i:0;s:17:"ROLE_GLOBAL_ADMIN";}',
                'password' => $password,
                'last_login' => '2020-09-19 13:39:57',
            ],
            [
                'username' => 'kabinetas',
                'email' => 'antras@dantida.lt',
                'email_canonical' => 'antras@dantida.lt',
                'enabled' => 1,
                'is_delete' => 0,
                'first_name' => '2.',
                'last_name' => 'Kabinetas',
                'phone' => '  ',
                'position' => 'Kabinetas',
                'roles' => ['ROLE_LEADER_GUIDE'],
                'password' => 'deleted',
                'last_login' => null,
            ],
            [
                'username' => 'paulius',
                'email' => 'paulius@dantida.lt',
                'email_canonical' => 'paulius@dantida.lt',
                'enabled' => 0,
                'is_delete' => 0,
                'first_name' => 'Paulius',
                'last_name' => 'Petravičius',
                'phone' => '+37060531811',
                'position' => 'Chirurgas',
                'roles' => ['ROLE_ACOUNT_ADMIN', 'ROLE_RECEPTION'],
                'password' => $password,
                'last_login' => '',
            ],
        ]);

        $this->assertSame(['created' => 3, 'updated' => 0, 'logins' => 1], $result);

        $local = User::query()->where('email', 'admin@appoi.test')->first();
        $this->assertNotNull($local);
        $this->assertSame('admin', $local->username);

        $admin = User::query()->where('email', 'aivaras@example.test')->first();
        $this->assertNotNull($admin);
        $this->assertSame('aivaras', $admin->username);
        $this->assertSame('Aivaras', $admin->name);
        $this->assertSame(UserStatus::Archived, $admin->status);
        $this->assertTrue($admin->roles->contains(UserRole::Admin));
        $this->assertTrue(Hash::check('slaptas', $admin->password));
        $this->assertSame('2020-09-19 13:39:57', $admin->lastSuccessfulLogin?->created_at?->format('Y-m-d H:i:s'));

        $room = User::query()->where('email', 'antras@dantida.lt')->first();
        $this->assertNotNull($room);
        $this->assertSame(UserStatus::Active, $room->status);
        $this->assertNull($room->phone);
        $this->assertSame('2', $room->username);
        $this->assertTrue($room->roles->contains(UserRole::Room));
        $this->assertFalse(Hash::check('deleted', $room->password));
        $this->assertNull($room->lastSuccessfulLogin);

        $doctor = User::query()->where('email', 'paulius@dantida.lt')->first();
        $this->assertNotNull($doctor);
        $this->assertSame('paulius', $doctor->username);
        $this->assertSame(UserStatus::Disabled, $doctor->status);
        $this->assertTrue($doctor->roles->contains(UserRole::Doctor));
        $this->assertTrue($doctor->roles->contains(UserRole::Registrator));
        $this->assertSame(1, Log::query()->count());
    }
}
