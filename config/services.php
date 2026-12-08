<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    'identidad_simulada' => [
        'habilitada' => env('INVENTRA_IDENTIDAD_SIMULADA', false),
    ],

    'decolecta' => [
        'dni' => [
            'enabled' => env('DECOLECTA_DNI_ENABLED', false),
            'api_token' => env('DECOLECTA_API_TOKEN'),
            'production_enabled' => env('DECOLECTA_DNI_PRODUCTION_ENABLED', false),
            'connect_timeout' => 3,
            'timeout' => 8,
        ],
        'ruc' => [
            'enabled' => env('DECOLECTA_RUC_ENABLED', false),
            'api_token' => env('DECOLECTA_API_TOKEN'),
            'production_enabled' => env('DECOLECTA_RUC_PRODUCTION_ENABLED', false),
            'connect_timeout' => 3,
            'timeout' => 8,
        ],
        // LÃ­mite interno configurable; no representa la cuota ni facturaciÃ³n del proveedor.
        'limite_mensual_interno' => env('DECOLECTA_LIMITE_MENSUAL_INTERNO', 100),
        'umbral_advertencia' => env('DECOLECTA_UMBRAL_ADVERTENCIA', 80),
        'cache_segundos' => env('DECOLECTA_CACHE_SEGUNDOS', 86400),
        'limite_por_minuto' => env('DECOLECTA_LIMITE_POR_MINUTO', 5),
    ],

    // Compatibilidad con configuraciones antiguas; ConsultaIdentidadService usa decolecta.ruc.
    'consulta_ruc' => [
        'activo' => (bool) env('CONSULTA_RUC_ACTIVO', false),
    ],

];
