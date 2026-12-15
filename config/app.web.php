<?php

use craft\filters\Headers;

    return [
        'as headersFilter' => [
            'class' => Headers::class,
            'headers' => [
                // 'Content-Security-Policy' => "script-src 'self'",
                // 'Strict-Transport-Security' => 'max-age=31536000; includeSubDomains',
                // 'X-Frame-Options' => 'SAMEORIGIN',
                // 'X-Content-Type-Options' => 'nosniff',
                // 'Permissions-Policy' => '',
            ]
        ]
    ]
?>