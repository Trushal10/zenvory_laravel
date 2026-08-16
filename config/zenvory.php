<?php

/*
|--------------------------------------------------------------------------
| Zenvory domain configuration
|--------------------------------------------------------------------------
|
| A direct port of the Express build's src/config.js. The plan table, the
| marketplace list and the role -> permission matrix are the same values the
| Node server enforced, so a database seeded under the old stack keeps every
| limit and every permission decision it had.
|
*/

return [

    /* JWT. jsonwebtoken signed HS256 with { sub, ws, role } and expiresIn '7d';
       Support\Jwt reproduces that payload exactly, so a token minted by the old
       server still verifies here and vice versa. */
    'jwt' => [
        'secret' => env('JWT_SECRET', 'dev-secret-change-me'),
        'expiry' => env('JWT_EXPIRY', '7d'),
    ],

    /* AI manager. The feature works with no key at all — AiGroundingService answers
       from the same data snapshot using its built-in analyst. Setting a key upgrades
       the answer to Claude, grounded in that identical snapshot, so the numbers a
       seller sees under "What it sees" are the numbers either path reasoned over. */
    'ai' => [
        'key' => env('ANTHROPIC_API_KEY'),
        'model' => env('ANTHROPIC_MODEL', 'claude-opus-5'),
    ],

    /* Public support contact, read by the marketing site.
       ---------------------------------------------------------------------
       These used to be string constants at the top of the marketing bundle,
       with the WhatsApp number carrying a "replace before launch" comment that
       nothing enforced — a placeholder one deploy away from being the live
       number on a contact page. They are configuration now: the Blade shell
       serialises this block into the page (resources/views/app.blade.php) and
       lib/site.js reads it back, so changing the number that answers is an env
       edit and a cache clear, not a rebuild.

       `whatsapp` is digits only, country code included and nothing else —
       wa.me rejects +, spaces and dashes. An empty value is honest rather than
       broken: the site hides every WhatsApp route when it is unset instead of
       linking somewhere nobody is listening. */
    'support' => [
        'whatsapp' => preg_replace('/\D/', '', (string) env('ZENVORY_WHATSAPP', '')),
        'email' => env('ZENVORY_SUPPORT_EMAIL', 'support@zenvory.in'),
        'hours' => env('ZENVORY_SUPPORT_HOURS', 'Mon–Sat, 10:00–19:00 IST'),
    ],

    'plans' => [
        'free' => ['label' => 'Free', 'skuLimit' => 30, 'price' => 0, 'seats' => 2],
        'growth' => ['label' => 'Growth', 'skuLimit' => 500, 'price' => 499, 'seats' => 5],
        'scale' => ['label' => 'Scale', 'skuLimit' => 5000, 'price' => 999, 'seats' => 15],
        'enterprise' => ['label' => 'Enterprise', 'skuLimit' => 100000, 'price' => 2499, 'seats' => 100],
    ],

    /* Places a seller can tick during business setup. Only the slug is stored,
       in workspaces.marketplaces as a comma-separated string; the labels live
       here so the server and the setup wizard cannot drift apart. */
    'marketplaces' => [
        ['slug' => 'meesho', 'label' => 'Meesho'],
        ['slug' => 'flipkart', 'label' => 'Flipkart'],
        ['slug' => 'amazon', 'label' => 'Amazon'],
        ['slug' => 'myntra', 'label' => 'Myntra'],
        ['slug' => 'ajio', 'label' => 'Ajio'],
        ['slug' => 'own_website', 'label' => 'Own website'],
        ['slug' => 'other', 'label' => 'Other'],
    ],

    /* Role -> permission matrix. Enforced server-side, mirrored in the client
       for UI gating only — a forged client still gets 403. */
    'permissions' => [
        'owner' => ['view', 'import_data', 'manage_products', 'adjust_stock', 'manage_orders', 'manage_returns', 'manage_claims', 'manage_jobworks', 'manage_catalogs', 'manage_mapping', 'manage_tasks', 'use_ai', 'export_reports', 'manage_team', 'manage_settings', 'manage_billing'],
        'admin' => ['view', 'import_data', 'manage_products', 'adjust_stock', 'manage_orders', 'manage_returns', 'manage_claims', 'manage_jobworks', 'manage_catalogs', 'manage_mapping', 'manage_tasks', 'use_ai', 'export_reports', 'manage_team', 'manage_settings'],
        'manager' => ['view', 'import_data', 'manage_products', 'adjust_stock', 'manage_orders', 'manage_returns', 'manage_claims', 'manage_jobworks', 'manage_catalogs', 'manage_mapping', 'manage_tasks', 'use_ai', 'export_reports'],
        /* Staff work the floor: they receive returns and adjust stock, and they
           own their task list and can ask the AI manager — but the catalogue,
           mapping and imports stay with a manager. */
        'staff' => ['view', 'adjust_stock', 'manage_returns', 'manage_claims', 'manage_tasks', 'use_ai'],
        'viewer' => ['view'],
    ],
];
