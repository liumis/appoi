<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\User;
use App\Support\FirstAdmin;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class FirstAdminMigrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_an_empty_database_gets_a_temporary_admin(): void
    {
        $this->assertTrue(FirstAdmin::createWhenNoUsers());

        $admin = User::query()->sole();
        $this->assertSame('admin', $admin->username);
        $this->assertTrue(Hash::check('admin', $admin->password));
        $this->assertTrue($admin->roles->contains(UserRole::Admin));
    }

    public function test_existing_users_are_left_alone(): void
    {
        $user = User::factory()->create(['username' => 'jonas']);

        $this->assertFalse(FirstAdmin::createWhenNoUsers());

        $this->assertSame([$user->id], User::query()->pluck('id')->all());
    }
}
