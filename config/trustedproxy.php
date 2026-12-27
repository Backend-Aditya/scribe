<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Trusted Proxies
    |--------------------------------------------------------------------------
    |
    | Proxies whose X-Forwarded-* headers are believed. Use "*" only when the
    | application cannot be reached except through the load balancer.
    |
    */

    'proxies' => env('TRUSTED_PROXIES'),

];
