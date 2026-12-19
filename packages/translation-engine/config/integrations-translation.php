<?php

/*
| The translators as outside APIs, for the API gateway (merged into
| config('integrations.integrations')). A project can override any of these
| under the same keys in its own config/integrations.php.
*/

return [
    'openai_translation' => [
        'name' => 'Website translation (OpenAI)',
        'provider' => 'openai',
        // The key is only ever sent to these hosts, and only over HTTPS.
        'allowed_hosts' => ['api.openai.com'],
        'timeout' => (int) env('TRANSLATION_API_TIMEOUT', 30),
        // Alert emails link here.
        'admin_route' => 'translation-engine.translator',
    ],

    // Backup translator (config translation.fallback). Same limits as the main
    // one; its key goes only to the host of its own address.
    'translation_fallback' => [
        'name' => 'Website translation backup',
        'provider' => 'openai_compatible',
        'allowed_hosts' => array_values(array_filter([parse_url((string) env('TRANSLATION_FALLBACK_API_URL', ''), PHP_URL_HOST)])) ?: ['not-configured.invalid'],
        'timeout' => (int) env('TRANSLATION_API_TIMEOUT', 30),
        'admin_route' => 'translation-engine.translator',
    ],
];
