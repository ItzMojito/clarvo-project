<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Trusted Proxies
    |--------------------------------------------------------------------------
    |
    | Set TRUST_PROXIES=* when running behind reverse proxies such as
    | Hugging Face Spaces, Render, Cloudflare, or Nginx so Laravel preserves
    | HTTPS scheme and client IP headers.
    |
    */

    'proxies' => env('TRUST_PROXIES'),

];
