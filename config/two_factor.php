<?php

return [
    // Two-step login for staff, administrators, developers and sellers.
    // Only set this to false in an emergency, when nobody can get in.
    'required' => env('TWO_FACTOR_REQUIRED', true),

    // The name shown in the authenticator app.
    'issuer' => env('TWO_FACTOR_ISSUER', env('APP_NAME', 'Admin') . ' Admin'),
];
