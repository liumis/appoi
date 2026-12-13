<?php

return [

    'management_schema' => [

        'actions' => [

            'label' => 'El. pašto kodai',

            'below_content' => 'Prisijungiant į nurodytą el. paštą atsiunčiamas 6 skaitmenų kodas.',

            'messages' => [
                'enabled' => 'Įjungta',
                'disabled' => 'Išjungta',
            ],

        ],

    ],

    'login_form' => [

        'label' => 'Siųsti kodą el. paštu',

        'code' => [

            'label' => 'Įveskite 6 skaitmenų kodą, išsiųstą el. paštu',

            'validation_attribute' => 'kodas',

            'actions' => [

                'resend' => [

                    'label' => 'Siųsti naują kodą',

                    'notifications' => [

                        'resent' => [
                            'title' => 'Išsiuntėme naują kodą',
                        ],

                        'throttled' => [
                            'title' => 'Per daug bandymų. Palaukite ir bandykite dar kartą.',
                        ],

                    ],

                ],

            ],

            'messages' => [

                'invalid' => 'Kodas neteisingas.',

            ],

        ],

    ],

];
