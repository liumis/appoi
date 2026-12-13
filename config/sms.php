<?php

return [

    'url' => env('SMS_GATEWAY_URL', 'https://sms.liumis.com'),

    'key' => env('SMS_GATEWAY_KEY'),

    'enabled' => filter_var(env('SMS_GATEWAY_ENABLED', false), FILTER_VALIDATE_BOOLEAN),

];
