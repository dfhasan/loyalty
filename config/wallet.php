<?php

/*
| Wallet integrations. Nothing here is faked: when a credential is missing, the platform reports
| isConfigured() === false, the UI hides its button and the download endpoints answer 503
| `wallet_not_configured`. See SETUP.md for how to obtain each credential.
*/

return [
    'apple' => [
        // Pass Type ID registered in the Apple Developer portal, e.g. pass.com.example.loyalty
        'pass_type_identifier' => env('APPLE_PASS_TYPE_ID'),
        // 10-character Apple Developer Team ID
        'team_identifier' => env('APPLE_TEAM_ID'),
        // PEM certificate and PEM private key exported from the Pass Type ID certificate (.p12)
        'certificate_path' => env('APPLE_PASS_CERT', storage_path('app/private/wallet/apple/pass.pem')),
        'key_path' => env('APPLE_PASS_KEY', storage_path('app/private/wallet/apple/pass.key')),
        'key_password' => env('APPLE_PASS_KEY_PASSWORD', ''),
        // Apple WWDR intermediate (G4), PEM
        'wwdr_path' => env('APPLE_WWDR_CERT', storage_path('app/private/wallet/apple/wwdr.pem')),
        // Must be HTTPS in production; Wallet calls {url}/v1/... on this base.
        'web_service_url' => env('APPLE_WEB_SERVICE_URL', rtrim((string) env('APP_URL', 'http://localhost'), '/').'/api/apple'),
        // https://api.sandbox.push.apple.com for development passes
        'apns_host' => env('APPLE_APNS_HOST', 'https://api.push.apple.com'),
        'organization_name' => env('APPLE_ORGANIZATION_NAME', env('APP_NAME', 'Loyalty')),
    ],

    'google' => [
        // Issuer ID from the Google Pay & Wallet Console (numeric string)
        'issuer_id' => env('GOOGLE_WALLET_ISSUER_ID'),
        // Service-account JSON key with the Wallet Object Issuer role on that issuer
        'service_account_path' => env('GOOGLE_WALLET_SERVICE_ACCOUNT', storage_path('app/private/wallet/google/service-account.json')),
        // Sites allowed to show the Save button (JWT `origins`)
        'origins' => array_values(array_filter(explode(',', (string) env('GOOGLE_WALLET_ORIGINS', env('APP_URL', 'http://localhost'))))),
        'base_uri' => 'https://walletobjects.googleapis.com/walletobjects/v1/',
    ],
];
