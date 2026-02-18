<?php declare(strict_types=1);

return [
    'api' => [
        'prefix' => 'api/v1',
    ],

    'openapi' => [
        'title'   => 'My API',
        'version' => '1.0.0',
    ],

    'log' => [
        'file' => __DIR__ . '/../storage/logs/app.log',
    ],

    'cors' => [
        // POZOR: '*' nikdy nepoužívej v produkci — nastav konkrétní domény:
        // 'allowed_origins' => ['https://app.example.com'],
        'allowed_origins' => ['*'],
        'allowed_methods' => 'GET, POST, PUT, PATCH, DELETE, OPTIONS',
        'allowed_headers' => 'Content-Type, Authorization, X-Requested-With',
        'max_age' => 86400,
    ],
];
