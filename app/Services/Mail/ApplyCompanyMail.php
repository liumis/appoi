<?php

namespace App\Services\Mail;

use App\Models\CompanySetting;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;

class ApplyCompanyMail
{
    public static function apply(): void
    {
        if (! Schema::hasTable('company_settings')) {
            return;
        }

        $setting = CompanySetting::query()->first();

        if ($setting === null) {
            return;
        }

        $config = [];

        if (filled($setting->resend_api_key)) {
            $config['mail.default'] = 'resend';
            $config['services.resend.key'] = $setting->resend_api_key;
        }

        if (filled($setting->mail_from_address)) {
            $config['mail.from.address'] = $setting->mail_from_address;
        }

        if (filled($setting->mail_from_name)) {
            $config['mail.from.name'] = $setting->mail_from_name;
        } elseif (filled($setting->name)) {
            $config['mail.from.name'] = $setting->name;
        }

        if ($config === []) {
            return;
        }

        config($config);

        if (filled($setting->resend_api_key)) {
            Mail::purge('resend');
        }
    }
}
