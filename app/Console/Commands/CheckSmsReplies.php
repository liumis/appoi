<?php

namespace App\Console\Commands;

use App\Services\Sms\SmsReplies;
use Illuminate\Console\Command;

class CheckSmsReplies extends Command
{
    protected $signature = 'sms:replies';

    protected $description = 'Patikrina SMS atsakymus ir pažymi patvirtintus vizitus';

    public function handle(SmsReplies $replies): int
    {
        $result = $replies->check();

        if (! $result['enabled']) {
            $this->warn('SMS siuntimas išjungtas.');

            return self::SUCCESS;
        }

        $this->info("Patvirtinta: {$result['confirmed']}. Atsisakyta: {$result['declined']}. Kiti: {$result['other']}.");

        return self::SUCCESS;
    }
}
