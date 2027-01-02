<?php

declare(strict_types=1);

// Offline app licences. Keys are Ed25519 (libsodium), base64. Make a pair with `php artisan offline:keygen`;
// the secret key goes only in the server .env, the public key is built into the offline app.
return [
    'secret_key' => env('OFFLINE_LICENCE_SECRET_KEY'),
    'public_key' => env('OFFLINE_LICENCE_PUBLIC_KEY'),
];
