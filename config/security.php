<?php

return [

    /*
    |--------------------------------------------------------------------------
    | HTTP security headers
    |--------------------------------------------------------------------------
    |
    | Sent on every response by App\Http\Middleware\SecurityHeaders.
    |
    | csp: "enforce" blocks anything the policy doesn't allow. "report-only"
    | sends the same policy as Content-Security-Policy-Report-Only: nothing is
    | blocked, the browser console only lists what would have been. Use it as
    | a quick way back if a page breaks after a deploy (edit .env, then
    | `php artisan config:cache`). "off" sends no policy at all.
    |
    | hsts_max_age: seconds a browser keeps to HTTPS for this host after one
    | secure visit. Only sent over HTTPS. 0 turns the header off.
    |
    */

    'csp' => env('SECURITY_CSP', 'enforce'),

    'hsts_max_age' => (int) env('SECURITY_HSTS_MAX_AGE', 31536000),

];
