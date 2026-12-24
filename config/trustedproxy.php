<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Trusted Proxies
    |--------------------------------------------------------------------------
    |
    | A proxy in front of the app, such as Umbrel's, tells it which address
    | the visitor opened and whether they used HTTPS. Anyone can send those
    | headers, so they are ignored unless the proxy is named here. List IP
    | addresses or ranges, separated by commas.
    |
    | The proxy must set X-Forwarded-Proto, X-Forwarded-For and
    | X-Forwarded-Host, with the port in the host unless it is 443.
    |
    */

    'proxies' => env('TRUSTED_PROXIES'),

];
