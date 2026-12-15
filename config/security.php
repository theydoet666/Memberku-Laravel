<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Security headers
    |--------------------------------------------------------------------------
    |
    | Applied to every web response. CSP is intentionally limited to framing,
    | base URI, and form actions because Livewire/Alpine require inline
    | scripts and evaluate expressions at runtime.
    |
    */
    'headers' => [
        'enabled' => (bool) env('SECURITY_HEADERS_ENABLED', true),
        'frame_options' => env('SECURITY_FRAME_OPTIONS', 'DENY'),
        'referrer_policy' => env('SECURITY_REFERRER_POLICY', 'strict-origin-when-cross-origin'),
        'permissions_policy' => env(
            'SECURITY_PERMISSIONS_POLICY',
            'camera=(self), microphone=(), geolocation=()',
        ),
    ],

    /*
    |--------------------------------------------------------------------------
    | HTTPS / HSTS
    |--------------------------------------------------------------------------
    */
    'force_https' => (bool) env('SECURITY_FORCE_HTTPS', false),

    /*
    |--------------------------------------------------------------------------
    | Trusted proxies
    |--------------------------------------------------------------------------
    |
    | Comma-separated IPs/CIDRs of load balancers or reverse proxies. Required
    | when TLS terminates before the application so X-Forwarded-Proto and the
    | client IP are trusted. Leave empty when the app terminates TLS directly.
    |
    */
    'trusted_proxies' => array_values(array_filter(array_map(
        'trim',
        explode(',', (string) env('TRUSTED_PROXIES', '')),
    ))),

    'hsts' => [
        'enabled' => (bool) env('SECURITY_HSTS_ENABLED', true),
        'max_age' => (int) env('SECURITY_HSTS_MAX_AGE', 31536000),
        'include_subdomains' => (bool) env('SECURITY_HSTS_INCLUDE_SUBDOMAINS', true),
        'preload' => (bool) env('SECURITY_HSTS_PRELOAD', false),
    ],
];
