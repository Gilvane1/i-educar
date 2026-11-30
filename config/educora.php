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

    // Entrada única (código da escola -> usuário/senha -> Diário ou Gestão)
    'portal' => [
        // Segredo compartilhado com o i-Diário (mesmo valor em EDUCORA_PORTAL_SECRET nos dois). Vazio = só Gestão.
        'secret' => env('EDUCORA_PORTAL_SECRET'),
        // Endereço do i-Diário visto pelo SERVIDOR do i-Educar (rede interna) e o Host da entidade no diário
        'idiario_internal_url' => env('EDUCORA_IDIARIO_URL_INTERNA', 'http://host.docker.internal:3000'),
        'idiario_host' => env('EDUCORA_IDIARIO_HOST', 'localhost'),
        // Endereço do i-Diário visto pelo NAVEGADOR
        'idiario_public_url' => env('EDUCORA_IDIARIO_URL_PUBLICA', 'http://localhost:3000'),
    ],
];
