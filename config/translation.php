<?php

use Itqan\TranslationEngine\Http\Middleware\ReportTranslationChanges;

/*
|--------------------------------------------------------------------------
| HRMS translation: this project's settings for the translation engine
|--------------------------------------------------------------------------
|
| The engine is in packages/translation-engine (copied from the ITQAN website),
| with every setting and its default in packages/translation-engine/config/translation.php.
| Only what differs for HRMS is written here. Languages: English (the source)
| and Simplified Chinese, added by a migration.
|
*/

return [
    'prompt' => [
        'about' => 'an HR management system (HRMS) used by employees, line managers and HR staff: onboarding, profiles, documents and approvals',
    ],

    // HRMS has no background worker by default, so translation work runs at once
    // (from the scheduler, the admin, or php artisan translation:backfill).
    // Set TRANSLATION_QUEUE_CONNECTION=database when a queue worker is running.
    'queue' => [
        'connection' => env('TRANSLATION_QUEUE_CONNECTION', 'sync'),
        'name' => env('TRANSLATION_QUEUE', 'translations'),
    ],

    // Fixed wording of the screens: config/ui_text.php, printed with @ui('group.key') or App\Support\Ui::t().
    'page_text' => [
        'config' => 'ui_text',
        'directive' => 'ui',
    ],

    // Admin screens inside HRMS, for anyone holding translations.update (a Super Admin by default).
    'admin' => [
        'enabled' => true,
        // Hide the technical explanations; admins here only need the screens.
        'show_help' => false,
        'prefix' => 'translations',
        'middleware' => ['web', 'auth', 'can:translations.update', ReportTranslationChanges::class],
        'layout' => 'layouts.translation-admin',
        'home' => '/',
    ],

    // HRMS chooses the language per user (header switcher), not by web address.
    'locale' => [
        'reserved_slugs' => [],
        'home_route' => null,
    ],

    // Personal data is never sent to a translator.
    'never_translate_fields' => ['email', 'phone', 'mobile', 'password', 'token', 'secret', 'api_key', 'ip', 'address_line', 'name', 'nid', 'passport'],

    // Words kept as written. Only used until the glossary table exists; then edit them in Translations > Glossary.
    'glossary' => ['HRMS', 'HR', 'HOD', 'SLA', 'ID'],
];
