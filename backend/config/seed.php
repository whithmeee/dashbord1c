<?php

return [
    'admin' => [
        'name' => env('SEED_ADMIN_NAME'),
        'email' => env('SEED_ADMIN_EMAIL'),
        'password' => env('SEED_ADMIN_PASSWORD'),
    ],
    'companies' => [
        [
            'name' => env('SEED_COMPANY_ALPHA_NAME'),
            'email' => env('SEED_COMPANY_ALPHA_EMAIL'),
            'password' => env('SEED_COMPANY_ALPHA_PASSWORD'),
        ],
        [
            'name' => env('SEED_COMPANY_BETA_NAME'),
            'email' => env('SEED_COMPANY_BETA_EMAIL'),
            'password' => env('SEED_COMPANY_BETA_PASSWORD'),
        ],
        [
            'name' => env('SEED_COMPANY_GAMMA_NAME'),
            'email' => env('SEED_COMPANY_GAMMA_EMAIL'),
            'password' => env('SEED_COMPANY_GAMMA_PASSWORD'),
        ],
    ],
];
