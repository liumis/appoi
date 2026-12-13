<?php

namespace Tests\Feature;

use App\Enums\UserStatus;
use App\Models\Log;
use App\Models\User;
use App\Services\Usernames;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class UsernameTest extends TestCase
{
    use RefreshDatabase;

    public function test_duplicate_first_names_use_surname_without_a_space(): void
    {
        $assigned = Usernames::assign([
            ['id' => 6, 'name' => 'Paulius', 'surname' => 'Petravičius', 'status' => 'active'],
            ['id' => 28, 'name' => 'Paulius', 'surname' => 'Konopko', 'status' => 'active'],
            ['id' => 27, 'name' => 'Paulius', 'surname' => 'Konopko', 'status' => 'archived'],
            ['id' => 21, 'name' => 'Laura', 'surname' => 'Rupšė', 'status' => 'disabled'],
            ['id' => 24, 'name' => 'Laura', 'surname' => 'Bolskienė', 'status' => 'active'],
            ['id' => 3, 'name' => '2.', 'surname' => 'Kabinetas', 'status' => 'active'],
            ['id' => 9, 'name' => 'Agnė', 'surname' => 'Markevičienė', 'status' => 'active'],
        ]);

        $this->assertSame('paulius', $assigned[6]);
        $this->assertSame('pauliuskonopko', $assigned[28]);
        $this->assertSame('pauliuskonopko2', $assigned[27]);
        $this->assertSame('laura', $assigned[24]);
        $this->assertSame('laurarupse', $assigned[21]);
        $this->assertSame('2', $assigned[3]);
        $this->assertSame('agne', $assigned[9]);
    }

    public function test_apply_rewrites_usernames_and_matching_logs(): void
    {
        $first = User::factory()->create([
            'username' => 'Laura_20230110123219',
            'name' => 'Laura',
            'surname' => 'Rupšė',
            'status' => UserStatus::Disabled,
        ]);
        $second = User::factory()->create([
            'username' => 'Laura_20240129091009',
            'name' => 'Laura',
            'surname' => 'Bolskienė',
            'status' => UserStatus::Active,
        ]);

        Log::query()->create([
            'user_id' => $second->id,
            'username' => 'Laura_20240129091009',
            'action' => Log::ACTION_LOGIN,
            'success' => true,
        ]);

        $changed = Usernames::apply();

        $this->assertSame(2, $changed);
        $this->assertSame('laura', $second->fresh()->username);
        $this->assertSame('laurarupse', $first->fresh()->username);
        $this->assertSame('laura', Log::query()->first()->username);
    }

    public function test_stored_usernames_replace_lithuanian_letters(): void
    {
        $user = User::factory()->create([
            'username' => 'agnė',
            'name' => 'Agnė',
            'surname' => 'Markevičienė',
        ]);
        $kept = User::factory()->create([
            'username' => 'agne',
            'name' => 'Agne',
            'surname' => 'Kita',
        ]);

        Log::query()->create([
            'user_id' => $user->id,
            'username' => 'agnė',
            'action' => Log::ACTION_LOGIN,
            'success' => true,
        ]);

        $changed = Usernames::latinizeStored();

        $this->assertSame(1, $changed);
        $this->assertSame('agne2', $user->fresh()->username);
        $this->assertSame('agne', $kept->fresh()->username);
        $this->assertSame('agne2', Log::query()->first()->username);
    }
}
