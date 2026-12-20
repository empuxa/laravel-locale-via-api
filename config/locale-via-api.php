<?php

declare(strict_types=1);

return [
    'locales' => ['en', 'de'],
    'flatten' => false,

    // A configured locale that supplies missing keys for other locales.
    'fallback_locale' => null,

    'load_vendor_files' => true,
    // null permits all vendor packages. An empty list permits none.
    'vendor_safelist' => null,

    // Include lang/{locale}.json under the @json group.
    'load_json' => false,

    // Exact group names, e.g. ['auth', 'admin.users', 'vendor.demo.ui', '@json'].
    // null permits all groups. An empty list permits none.
    'groups' => null,

    'cache' => [
        'enabled' => false,
        // null uses the application's default cache store.
        'driver' => null,
        'duration' => 3600,
        'prefix' => 'locale-via-api:',
    ],
];
