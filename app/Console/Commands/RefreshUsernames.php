<?php

namespace App\Console\Commands;

use App\Services\Usernames;
use Illuminate\Console\Command;

class RefreshUsernames extends Command
{
    protected $signature = 'users:refresh-usernames';

    protected $description = 'Vartotojo vardą sudaro vardas mažosiomis, o dubliui vardas ir pavardė be tarpo';

    public function handle(): int
    {
        $changed = Usernames::apply();

        $this->info("Pakeista vartotojo vardų: {$changed}.");

        return self::SUCCESS;
    }
}
