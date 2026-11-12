<?php

return [
    'skautis_app_id' => env('SKAUTIS_APP_ID', ''),
    'skautis_test' => (bool) env('SKAUTIS_TEST', true),
    'demo_login' => (bool) env('DEMO_LOGIN', false),
    'admin_usernames' => array_filter(array_map('trim', explode(',', (string) env('ADMIN_USERNAMES', '')))),
    'admin_roles' => ['Středisko: vedoucí/admin'],
    'unit_number' => env('UNIT_NUMBER', ''),
    'calendar_ics_url' => env('CALENDAR_ICS_URL', ''),
    'calendar_filter' => env('CALENDAR_FILTER', ''),
    'version' => '1.6.0',

    /** Novinky aplikace, nejnovější verze nahoře. */
    'release_notes' => [
        [
            'version' => '1.6.0',
            'date' => '2026-11-12',
            'changes' => [
                'Aplikace je přepsána do frameworku Laravel.',
                'Po přihlášení se do seznamu rolí v administraci zapisují všechny aktivní role uživatele z jednotky nastavené v aplikaci (unit_number).',
            ],
        ],
    ],
];
