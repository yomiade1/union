<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Lookup hash key
    |--------------------------------------------------------------------------
    |
    | A separate key for HMAC lookups (phone hashes and similar), kept apart
    | from APP_KEY. Base64, 32 bytes. See docs/SECURITY.md.
    |
    */

    'hash_key' => env('HASH_KEY'),

    /*
    |--------------------------------------------------------------------------
    | Install token
    |--------------------------------------------------------------------------
    |
    | Needed once to run the installer wizard. Remove it after install.
    |
    */

    'install_token' => env('INSTALL_TOKEN'),

];
