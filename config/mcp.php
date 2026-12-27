<?php

// Overrides for laravel/mcp (the rest comes from the package defaults).
return [
    // Who may register as an OAuth client and receive login redirects: Claude, and our own
    // Qaris bot. Anything listed here can ask an admin for access, so keep the list short.
    // `https://*.domain` allows every subdomain (see WildcardOAuthRegisterController).
    'redirect_domains' => [
        // The Qaris bot signs in on the computer it runs on. This also allows localhost and
        // [::1], on any port.
        'http://127.0.0.1',
        'https://claude.ai',
        'https://claude.com',
        'https://qaris.io',
        'https://*.qaris.io',
        'https://qaris.co.zw',
        'https://*.qaris.co.zw',
        'https://qaris.si',
        'https://*.qaris.si',
    ],
];
