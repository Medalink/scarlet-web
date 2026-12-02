<?php

return [

    // Sign-in. Only `openid` is requested, so no email, name or picture is ever returned.
    'battlenet' => [
        'client_id' => env('BATTLENET_CLIENT_ID'),
        'client_secret' => env('BATTLENET_CLIENT_SECRET'),
        'redirect' => env('BATTLENET_REDIRECT_URI', '/auth/battlenet/callback'),
        'region' => env('BATTLENET_REGION', 'us'),
    ],

];
