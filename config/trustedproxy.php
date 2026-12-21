<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Trusted Proxies
    |--------------------------------------------------------------------------
    | Only these addresses may set X-Forwarded-* headers (host, scheme, client
    | IP). Default: Nginx on the same server (IPv4 and IPv6 loopback). Comma-separated; add the
    | Cloudflare ranges when the domain is proxied through Cloudflare.
    */
    'proxies' => env('TRUSTED_PROXIES', '127.0.0.1,::1'),
];
