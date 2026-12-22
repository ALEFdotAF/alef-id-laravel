<?php

return [
    'issuer' => env('ALEF_ID_ISSUER', 'https://id.alef.example'),
    'client_id' => env('ALEF_ID_CLIENT_ID', ''),
    'client_secret' => env('ALEF_ID_CLIENT_SECRET'),
    'redirect_uri' => env('ALEF_ID_REDIRECT_URI'),
    'post_logout_redirect_uri' => env('ALEF_ID_POST_LOGOUT_REDIRECT_URI'),
    'scopes' => array_values(array_filter(array_map(
        'trim',
        explode(' ', env('ALEF_ID_SCOPES', 'openid profile email')),
    ))),
    'guard' => env('ALEF_ID_GUARD'),
    'user_model' => env('ALEF_ID_USER_MODEL', 'App\\Models\\User'),
    'provisioner' => null,
    'session_key' => 'alef_id',
    'home' => env('ALEF_ID_HOME', '/'),
    'locale' => env('ALEF_ID_LOCALE'),
    'allow_insecure_http' => (bool) env('ALEF_ID_ALLOW_INSECURE_HTTP', false),
    'routes' => [
        'enabled' => true,
        'prefix' => 'alef-id',
        'middleware' => ['web'],
        'login' => '/login',
        'callback' => '/callback',
        'logout' => '/logout',
        'throttle' => '6,1',
    ],
    'http' => [
        'timeout' => 10.0,
        'connect_timeout' => 5.0,
    ],
    'clock_skew' => 60,
];
