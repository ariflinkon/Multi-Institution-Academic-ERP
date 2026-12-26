<?php

return [
    // The product code on geckox.net and on the licence server. Never shown to customers.
    'code' => 'geckox-academy',

    // The website that keeps accounts, sign-in (Google, Facebook, e-mail) and packages. See docs/hub.md.
    'hub' => [
        'url' => env('HUB_URL', 'https://geckox.net'),
        'secret' => env('ACADEMY_TOOL_SECRET'),
        'fresh_minutes' => 15,
    ],

    // The name and colours until a super admin saves others on the Branding page. The same values are in ui/src/tokens.css.
    // The main colour is slate and not green, because GeckoX itself is green.
    'brand' => ['name' => 'স্কুল, মাদ্রাসা ও কোচিং', 'name_en' => 'School, Madrasa & Coaching', 'colours' => ['main' => '#2A3150', 'accent' => '#F28C28', 'deep' => '#1C2138', 'ground' => '#F4F6F5', 'ink' => '#17211C']],

    // The four families of institutes. A package belongs to one of them, so each can have its own price.
    'families' => ['kg', 'school', 'madrasa', 'coaching'],
    'packages' => ['mobile', 'web', 'both'],

    // The phone app. The id is also the address the browser goes back to after signing in; it is the same in ui/capacitor.config.ts and can never change once the app is in a store.
    'app' => ['id' => 'net.geckox.academy'],
];
