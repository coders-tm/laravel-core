<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Application Environment
    |--------------------------------------------------------------------------
    |
    | This value determines the "environment" your application is currently
    | running in. This may determine how you prefer to configure various
    | services the application utilizes. Set this in your ".env" file.
    |
    */
    'domain' => env('APP_DOMAIN', parse_url(env('APP_URL', 'http://localhost'), PHP_URL_HOST)),
    'api_prefix' => env('APP_API_PREFIX', 'api'),
    'admin_prefix' => env('APP_ADMIN_PREFIX', 'admin'),
    'tunnel_domain' => env('TUNNEL_WEB_DOMAIN', null),
    'reset_password_url' => env('RESET_PASSWORD_PAGE', '/auth/reset-password'),
    'admin_email' => env('APP_ADMIN_EMAIL', null),
    'settings_path' => env('SETTINGS_PATH', resource_path('settings.json')),

    /*
    | When enabled, writes to the settings file acquire an exclusive lock to
    | guard the read-modify-write cycle against concurrent writers. Writes are
    | always atomic (temp file + rename) regardless of this option.
    */
    'settings_lock' => env('SETTINGS_LOCK', true),

    /*
    |--------------------------------------------------------------------------
    | Application URL
    |--------------------------------------------------------------------------
    |
    | This URL is used by the console to properly generate URLs when using
    | the Artisan command line tool. You should set this to the root of
    | your application so that it is used when running Artisan tasks.
    |
    */

    'app_url' => env('APP_URL', 'http://localhost'),
    'admin_url' => env('APP_ADMIN_URL', 'http://localhost/admin'),

    /*
    |--------------------------------------------------------------------------
    | Settings to Config Override Mapping
    |--------------------------------------------------------------------------
    |
    | This configuration defines how app settings from the database override
    | Laravel's configuration values. When settings are loaded, the system will
    | automatically update the corresponding config values based on this mapping.
    |
    */

    'settings_override' => [
        'config' => [
            'alias' => 'app',
            'subscription' => 'coderstm.subscription',
            'checkout' => 'coderstm.shop',
            'email' => [
                'coderstm.admin_email',
                'mail.from.address',
            ],
            'name' => ['mail.from.name'],
            'currency' => 'stripe.currency',
            'lang' => 'stripe.locale',
        ],
        'payment-providers' => [
            'alias' => 'coderstm.payment-providers',
            'merge' => true,
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Currency Configuration
    |--------------------------------------------------------------------------
    |
    | Base currency is the system currency used for storage and calculations.
    | Display currency is determined per-request by middleware.
    |
    */

    'currency' => [
        // Supported currencies list (empty array means allow all)
        'supported' => array_filter(explode(',', env('APP_SUPPORTED_CURRENCIES', ''))),

        // Enable currency auto-detection by user address/IP
        'auto_detect' => (bool) env('CURRENCY_AUTO_DETECT', true),
    ],

    /*
    |--------------------------------------------------------------------------
    | Theme Asset Path Resolution
    |--------------------------------------------------------------------------
    |
    | This method determines the public path for theme assets during runtime.
    | It first checks for a `.public` file within the theme directory to define
    | a custom path for the assets. If the `.public` file exists and contains
    | a valid path, that path will be used. Otherwise, it defaults to
    | `public/themes/{themeName}`.
    |
    | This approach allows themes to have customizable asset paths, enabling
    | flexible directory structures when managing multiple themes with unique
    | asset requirements.
    |
    */

    'theme_public' => env('MIX_THEME_PUBLIC', false),

    /*
    |--------------------------------------------------------------------------
    | NPM Binary Path Configuration
    |--------------------------------------------------------------------------
    |
    | This configuration defines the path to the npm binary used for
    | building themes within the application. The path can be set in
    | the .env file as 'NPM_BIN_PATH'. If it is not defined, it
    | defaults to '/usr/bin'.
    |
    | By allowing the npm binary path to be configured dynamically,
    | this setup enables compatibility with various server environments,
    | ensuring that the application can locate the npm executable
    | regardless of where it is hosted.
    |
    | This flexibility is particularly useful for developers working
    | in different environments or deploying to servers with
    | unique directory structures.
    |
    */

    'npm_bin' => env('NPM_BIN_PATH', '/usr/bin'),

    /*
    |--------------------------------------------------------------------------
    | License Security Configuration
    |--------------------------------------------------------------------------
    |
    | These settings control the license verification and security system.
    | DO NOT modify these unless you understand the security implications.
    |
    */

    'app_id' => env('APP_ID', null),
    'product_id' => env('PRODUCT_ID', null),

    /*
    |--------------------------------------------------------------------------
    | Subscription
    |--------------------------------------------------------------------------
    |
    | Controls subscription-specific behaviors.
    |
    */

    'subscription' => [
        // When true, activating a late payer anchors from the open invoice's intended
        // start date (last unpaid period start) + plan duration; otherwise, uses today.
        'anchor_from_invoice' => (bool) env('SUBSCRIPTION_ANCHOR_FROM_INVOICE', true),

        // Grace period in days for overdue payments before subscription expires
        'grace_period_days' => (int) env('SUBSCRIPTION_GRACE_PERIOD_DAYS', 0),

        // Freeze configuration
        'freeze_fee' => (float) env('SUBSCRIPTION_FREEZE_FEE', 0.00), // Fee charged per freeze period
        'allow_freeze' => (bool) env('SUBSCRIPTION_ALLOW_FREEZE', true), // Enable/disable freeze functionality

        // Setup fee configuration
        'setup_fee' => (float) env('SUBSCRIPTION_SETUP_FEE', 0.00), // One-time admission fee
    ],

    /*
    |--------------------------------------------------------------------------
    | Shop
    |--------------------------------------------------------------------------
    |
    | This section contains configuration options related to the shop
    | functionality, including cart management, checkout processes,
    | and order handling.
    |
    */

    'shop' => [
        // Number of hours of inactivity before a cart is considered abandoned
        'abandoned_cart_hours' => (int) env('ABANDONED_CART_HOURS', 2),
    ],

    /*
    |--------------------------------------------------------------------------
    | Payment Providers Configuration
    |--------------------------------------------------------------------------
    |
    | Configuration for all payment gateway providers supported by Coderstm.
    | These values provide the defaults; per-tenant values may be overridden
    | through the `payment-methods` settings group.
    |
    */

    'payment-providers' => [
        'stripe' => [
            'name' => 'Stripe',
            'label' => 'Credit / Debit Card (Stripe)',
            'provider' => 'stripe',
            'enabled' => (bool) env('STRIPE_ENABLED', true),
            'test_mode' => (bool) env('STRIPE_TEST_MODE', true),
            'key' => env('STRIPE_KEY'),
            'secret' => env('STRIPE_SECRET'),
            'webhook_secret' => env('STRIPE_WEBHOOK_SECRET'),
            'supported_currencies' => array_filter(explode(',', env('STRIPE_SUPPORTED_CURRENCIES', ''))),
            'order' => 1,
        ],

        'paypal' => [
            'name' => 'PayPal',
            'label' => 'PayPal',
            'provider' => 'paypal',
            'enabled' => (bool) env('PAYPAL_ENABLED', false),
            'mode' => env('PAYPAL_MODE', 'sandbox'),
            'client_id' => env('PAYPAL_CLIENT_ID'),
            'client_secret' => env('PAYPAL_CLIENT_SECRET'),
            'webhook_url' => env('PAYPAL_WEBHOOK_URL'),
            'supported_currencies' => array_filter(explode(',', env('PAYPAL_SUPPORTED_CURRENCIES', ''))),
            'order' => 2,
        ],

        'gocardless' => [
            'name' => 'GoCardless',
            'label' => 'Direct Debit (GoCardless)',
            'provider' => 'gocardless',
            'enabled' => (bool) env('GOCARDLESS_ENABLED', false),
            'environment' => env('GOCARDLESS_ENVIRONMENT', 'sandbox'),
            'access_token' => env('GOCARDLESS_ACCESS_TOKEN'),
            'webhook_secret' => env('GOCARDLESS_WEBHOOK_SECRET'),
            'webhook_url' => env('GOCARDLESS_WEBHOOK_URL'),
            'supported_currencies' => array_filter(explode(',', env('GOCARDLESS_SUPPORTED_CURRENCIES', ''))),
            'order' => 3,
        ],

        'razorpay' => [
            'name' => 'Razorpay',
            'label' => 'Razorpay',
            'provider' => 'razorpay',
            'enabled' => (bool) env('RAZORPAY_ENABLED', false),
            'key_id' => env('RAZORPAY_API_KEY', env('RAZORPAY_KEY_ID')),
            'key_secret' => env('RAZORPAY_API_SECRET', env('RAZORPAY_KEY_SECRET')),
            'supported_currencies' => array_filter(explode(',', env('RAZORPAY_SUPPORTED_CURRENCIES', ''))),
            'order' => 4,
        ],

        'klarna' => [
            'name' => 'Klarna',
            'label' => 'Klarna',
            'provider' => 'klarna',
            'enabled' => (bool) env('KLARNA_ENABLED', false),
            'api_key' => env('KLARNA_API_KEY'),
            'api_secret' => env('KLARNA_API_SECRET'),
            'webhook_url' => env('KLARNA_WEBHOOK_URL'),
            'test_mode' => (bool) env('KLARNA_TEST_MODE', true),
            'supported_currencies' => array_filter(explode(',', env('KLARNA_SUPPORTED_CURRENCIES', ''))),
            'order' => 5,
        ],

        'mercadopago' => [
            'name' => 'MercadoPago',
            'label' => 'MercadoPago',
            'provider' => 'mercadopago',
            'enabled' => (bool) env('MERCADOPAGO_ENABLED', false),
            'public_key' => env('MERCADOPAGO_PUBLIC_KEY'),
            'access_token' => env('MERCADOPAGO_ACCESS_TOKEN'),
            'webhook_url' => env('MERCADOPAGO_WEBHOOK_URL'),
            'test_mode' => (bool) env('MERCADOPAGO_TEST_MODE', true),
            'supported_currencies' => array_filter(explode(',', env('MERCADOPAGO_SUPPORTED_CURRENCIES', ''))),
            'order' => 6,
        ],

        'paystack' => [
            'name' => 'Paystack',
            'label' => 'Paystack',
            'provider' => 'paystack',
            'enabled' => (bool) env('PAYSTACK_ENABLED', false),
            'public_key' => env('PAYSTACK_PUBLIC_KEY'),
            'secret_key' => env('PAYSTACK_SECRET_KEY'),
            'webhook_url' => env('PAYSTACK_WEBHOOK_URL'),
            'test_mode' => (bool) env('PAYSTACK_TEST_MODE', true),
            'supported_currencies' => array_filter(explode(',', env('PAYSTACK_SUPPORTED_CURRENCIES', ''))),
            'order' => 7,
        ],

        'xendit' => [
            'name' => 'Xendit',
            'label' => 'Xendit',
            'provider' => 'xendit',
            'enabled' => (bool) env('XENDIT_ENABLED', false),
            'public_key' => env('XENDIT_PUBLIC_KEY'),
            'secret_key' => env('XENDIT_SECRET_KEY'),
            'webhook_url' => env('XENDIT_WEBHOOK_URL'),
            'test_mode' => (bool) env('XENDIT_TEST_MODE', true),
            'supported_currencies' => array_filter(explode(',', env('XENDIT_SUPPORTED_CURRENCIES', ''))),
            'order' => 8,
        ],

        'flutterwave' => [
            'name' => 'Flutterwave',
            'label' => 'Flutterwave',
            'provider' => 'flutterwave',
            'enabled' => (bool) env('FLUTTERWAVE_ENABLED', false),
            'public_key' => env('FLUTTERWAVE_PUBLIC_KEY', env('FLUTTERWAVE_CLIENT_ID')),
            'secret_key' => env('FLUTTERWAVE_SECRET_KEY', env('FLUTTERWAVE_CLIENT_SECRET')),
            'encryption_key' => env('FLUTTERWAVE_ENCRYPTION_KEY'),
            'environment' => env('FLUTTERWAVE_TEST_MODE', true) ? 'sandbox' : 'live',
            'webhook_url' => env('FLUTTERWAVE_WEBHOOK_URL'),
            'test_mode' => (bool) env('FLUTTERWAVE_TEST_MODE', true),
            'supported_currencies' => array_filter(explode(',', env('FLUTTERWAVE_SUPPORTED_CURRENCIES', ''))),
            'order' => 9,
        ],

        'payu' => [
            'name' => 'PayU',
            'label' => 'PayU',
            'provider' => 'payu',
            'enabled' => (bool) env('PAYU_ENABLED', false),
            'merchant_key' => env('PAYU_MERCHANT_KEY'),
            'merchant_salt' => env('PAYU_MERCHANT_SALT'),
            'webhook_url' => env('PAYU_WEBHOOK_URL'),
            'test_mode' => (bool) env('PAYU_TEST_MODE', true),
            'supported_currencies' => array_filter(explode(',', env('PAYU_SUPPORTED_CURRENCIES', ''))),
            'order' => 10,
        ],

        'myfatoorah' => [
            'name' => 'MyFatoorah',
            'label' => 'MyFatoorah (Kuwait / GCC)',
            'provider' => 'myfatoorah',
            'enabled' => (bool) env('MYFATOORAH_ENABLED', false),
            'api_key' => env('MYFATOORAH_API_KEY', env('MYFATOORAH_TOKEN')),
            'webhook_secret' => env('MYFATOORAH_WEBHOOK_SECRET'),
            'country_iso' => env('MYFATOORAH_COUNTRY_ISO', 'KWT'),
            'test_mode' => (bool) env('MYFATOORAH_TEST_MODE', true),
            'webhook_url' => env('MYFATOORAH_WEBHOOK_URL'),
            'supported_currencies' => array_filter(explode(',', env('MYFATOORAH_SUPPORTED_CURRENCIES', 'KWD,SAR,BHD,AED,QAR,OMR,USD,EUR,GBP,JOD,EGP'))),
            'order' => 11,
        ],

        'wallet' => [
            'name' => 'Wallet',
            'label' => 'Account Wallet',
            'provider' => 'wallet',
            'enabled' => (bool) env('WALLET_ENABLED', true),
            // Automatically charge from wallet during subscription renewal if balance is available
            'auto_charge_on_renewal' => (bool) env('WALLET_AUTO_CHARGE_ON_RENEWAL', true),
            'order' => 11,
        ],

        'manual' => [
            'name' => 'Manual Payment',
            'label' => 'Bank Transfer / Manual',
            'provider' => 'manual',
            'enabled' => (bool) env('MANUAL_PAYMENT_ENABLED', true),
            'order' => 12,
        ],
    ],

];
