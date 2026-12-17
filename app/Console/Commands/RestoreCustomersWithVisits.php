<?php

namespace App\Console\Commands;

use App\Models\Customer;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class RestoreCustomersWithVisits extends Command
{
    protected $signature = 'customers:restore-with-visits';

    protected $description = 'Atkuria soft-delete pacientus, kurie turi arba turėjo vizitų';

    public function handle(): int
    {
        $query = Customer::onlyTrashed()
            ->whereHas('visits', fn ($visits) => $visits->withTrashed());

        $count = (clone $query)->count();

        if ($count === 0) {
            $this->info('Nėra ką atkurti.');

            return self::SUCCESS;
        }

        $restored = DB::transaction(fn (): int => $query->restore());

        $this->info('Atkurta pacientų: '.$restored.'.');

        return self::SUCCESS;
    }
}
