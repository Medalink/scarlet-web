<?php

return [

    'battlenet' => [
        'client_id' => env('BATTLENET_CLIENT_ID'),
        'client_secret' => env('BATTLENET_CLIENT_SECRET'),
        'redirect' => env('BATTLENET_REDIRECT_URI', '/auth/battlenet/callback'),
        'region' => env('BATTLENET_REGION', 'us'),
    ],

];
