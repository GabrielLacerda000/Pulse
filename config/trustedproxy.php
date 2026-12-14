<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Trusted Proxies
    |--------------------------------------------------------------------------
    |
    | Set this when a proxy terminates HTTPS in front of the app (Coolify,
    | Traefik, Caddy, a load balancer), so links and assets stay on https.
    | A comma separated list of addresses or subnets, or "*" for whoever
    | connects, safe only if the app cannot be reached except through it.
    | Read by Laravel's TrustProxies middleware.
    |
    */

    'proxies' => env('TRUSTED_PROXIES') ?: null,

];
