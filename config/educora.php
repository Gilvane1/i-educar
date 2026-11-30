<?php

/*
 * Educora — configurações lidas do .env do servidor. No .env.example ficam só nomes e valores fictícios.
 */
return [
    'whatsapp' => [
        // simulation (padrão, nada sai) | test (só para o número de teste) | production (exige também
        // autorização de administrador na tela de configurações de aniversários)
        'mode' => env('EDUCORA_WHATSAPP_MODE', 'simulation'),
        'test_phone' => env('EDUCORA_WHATSAPP_TEST_PHONE'),
        'wapi' => [
            'base_url' => env('WAPI_BASE_URL', 'https://api.w-api.app'),
            'instance_id' => env('WAPI_INSTANCE_ID'),
            'token' => env('WAPI_TOKEN'),
            'timeout' => env('WAPI_TIMEOUT_SECONDS', 15),
        ],
    ],
];
