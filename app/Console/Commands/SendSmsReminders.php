<?php

namespace App\Console\Commands;

use App\Services\Sms\SmsReminders;
use Illuminate\Console\Command;

class SendSmsReminders extends Command
{
    protected $signature = 'sms:remind {--date= : Siųsti tik šiai dienai (YYYY-MM-DD)}';

    protected $description = 'Išsiunčia SMS priminimus kitos dienos vizitams';

    public function handle(SmsReminders $reminders): int
    {
        $result = $reminders->send($this->option('date') ?: null);

        if (! $result['enabled']) {
            $this->warn('SMS siuntimas išjungtas.');

            return self::SUCCESS;
        }

        $this->info("Išsiųsta: {$result['sent']}. Praleista: {$result['skipped']}. Nepavyko: {$result['failed']}.");

        return self::SUCCESS;
    }
}
