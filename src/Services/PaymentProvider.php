<?php

namespace Coderstm\Services;

use Illuminate\Support\Collection;

/**
 * Config-backed payment provider registry.
 *
 * Replaces the legacy database-driven `Coderstm\Models\PaymentMethod` model.
 * Providers are declared in `config/coderstm.php` under `payment-providers`
 * and may be overridden per-tenant through the `payment-methods` settings group.
 */
class PaymentProvider
{
    public const STRIPE = 'stripe';

    public const RAZORPAY = 'razorpay';

    public const PAYPAL = 'paypal';

    public const GOCARDLESS = 'gocardless';

    public const KLARNA = 'klarna';

    public const MERCADOPAGO = 'mercadopago';

    public const PAYSTACK = 'paystack';

    public const XENDIT = 'xendit';

    public const FLUTTERWAVE = 'flutterwave';

    public const APPLE_PAY = 'apple_pay';

    public const GOOGLE_PAY = 'google_pay';

    public const PAYU = 'payu';

    public const DIRECT_DEBIT = 'direct_debit';

    public const MANUAL = 'manual';

    public const WALLET = 'wallet';

    /**
     * The config key holding all provider definitions.
     */
    public static function configKey(): string
    {
        return 'coderstm.payment-providers';
    }

    /**
     * Add or update a payment provider configuration dynamically.
     */
    public static function add(string $provider, array $config): void
    {
        if (array_key_exists('active', $config)) {
            $config['enabled'] = (bool) $config['active'];
            unset($config['active']);
        }

        $existing = config(static::configKey().".{$provider}", []);

        $merged = array_merge([
            'provider' => $provider,
            'enabled' => true,
        ], $existing, $config);

        if (isset($merged['credentials'])) {
            $merged['credentials'] = static::normalizeCredentials($merged['credentials']);
        }

        config([static::configKey().".{$provider}" => $merged]);
    }

    /**
     * Register (configure) a provider from attributes and return its DTO.
     */
    public static function create(array $attributes): PaymentMethod
    {
        $provider = $attributes['provider'] ?? null;

        static::add($provider, array_merge(['enabled' => true], $attributes));

        return static::findProvider($provider);
    }

    /**
     * Configure a provider if not already present.
     */
    public static function firstOrCreate(array $attributes, array $values = []): PaymentMethod
    {
        $provider = $attributes['provider'] ?? null;

        static::add($provider, array_merge($attributes, $values));

        return static::findProvider($provider);
    }

    /**
     * Normalize a credentials payload to a flat key => value map.
     */
    protected static function normalizeCredentials(mixed $credentials): array
    {
        if ($credentials instanceof Collection) {
            $credentials = $credentials->all();
        }

        if (! is_array($credentials)) {
            return [];
        }

        if (array_is_list($credentials)) {
            return collect($credentials)->mapWithKeys(function ($item) {
                if (is_array($item) && isset($item['key'])) {
                    return [$item['key'] => $item['value'] ?? null];
                }

                return [];
            })->all();
        }

        return $credentials;
    }

    /**
     * Remove a payment provider configuration.
     */
    public static function remove(string $provider): void
    {
        config()->offsetUnset(static::configKey().".{$provider}");
    }

    /**
     * Get all payment providers as DTOs, keyed by provider slug.
     *
     * @return Collection<string, PaymentMethod>
     */
    public static function all(): Collection
    {
        $providers = config(static::configKey(), []);

        return collect($providers)
            ->map(function ($config, $key) {
                if (! is_array($config)) {
                    return null;
                }

                $provider = $config['provider'] ?? $key;

                return PaymentMethod::fromArray(array_merge([
                    'id' => $provider,
                    'provider' => $provider,
                ], $config));
            })
            ->filter();
    }

    /**
     * Get enabled payment providers as DTOs.
     *
     * @return Collection<string, PaymentMethod>
     */
    public static function enabled(): Collection
    {
        return static::all()->filter(function (PaymentMethod $method) {
            return $method->enabled;
        });
    }

    /**
     * Check if a provider exists and is enabled.
     */
    public static function has(string $provider): bool
    {
        return static::enabled()->has($provider);
    }

    /**
     * Find an enabled provider's raw configuration array.
     */
    public static function find(string $provider): ?array
    {
        $config = config(static::configKey().".{$provider}");

        if (! is_array($config) || ! ($config['enabled'] ?? false)) {
            return null;
        }

        return array_merge(['provider' => $provider], $config);
    }

    /**
     * Find an enabled provider DTO.
     */
    public static function findProvider(string $provider): ?PaymentMethod
    {
        return static::enabled()->get($provider);
    }

    /**
     * Alias of findProvider returning the provider DTO.
     */
    public static function byProvider(string $provider): ?PaymentMethod
    {
        return static::findProvider($provider);
    }

    /**
     * Re-apply a provider's configuration to the runtime config.
     */
    public static function updateProviderCache(string $provider): void
    {
        static::applyProviderConfig($provider);
    }

    /**
     * Resolve the public attributes for a provider config array.
     */
    public static function getPublicKey(array $item): array
    {
        $method = PaymentMethod::fromArray($item);

        return [
            'public_key' => $method->publicKey,
            'environment' => $method->environment,
        ];
    }

    /**
     * Get providers for public checkout rendering.
     *
     * @return Collection<int, PaymentMethod>
     */
    public static function toPublic(): Collection
    {
        return static::enabled()
            ->sortBy(fn (PaymentMethod $method) => $method->order ?? 99)
            ->values();
    }

    /**
     * Map every provider's config onto the legacy top-level config keys
     * (stripe.*, paypal.*, gocardless.*, ...) so existing client factories
     * and processors continue to work without touching the database.
     */
    public static function syncConfig(): void
    {
        // Merge per-tenant overrides (stored in the JSON settings store) onto
        // the config defaults so missing keys (order, webhook_url, ...) persist.
        $overrides = app('settings')->get('coderstm.payment-providers', []);

        foreach ($overrides as $provider => $config) {
            if (is_array($config) && is_string($provider)) {
                static::add($provider, $config);
            }
        }

        foreach (static::all() as $provider => $method) {
            static::applyProviderConfig($provider);
        }
    }

    /**
     * Apply a single provider's configuration to the runtime config.
     */
    public static function applyProviderConfig(string $provider): void
    {
        $data = config(static::configKey().".{$provider}");

        if (! is_array($data)) {
            return;
        }

        $credentials = static::normalizeCredentials($data['credentials'] ?? []);
        $get = fn (string $key, $default = null) => $credentials[$key]
            ?? $credentials[strtoupper($key)]
            ?? ($data[$key] ?? $default);

        $enabled = $data['enabled'] ?? true;
        $testMode = (bool) ($data['test_mode'] ?? true);
        $mode = $data['mode'] ?? $data['environment'] ?? ($testMode ? 'sandbox' : 'live');
        $supported = $data['supported_currencies'] ?? [];

        $mapped = match ($provider) {
            static::STRIPE => [
                'stripe.id' => $provider,
                'stripe.key' => $get('key'),
                'stripe.secret' => $get('secret'),
                'stripe.webhook.secret' => $get('webhook_secret'),
                'stripe.enabled' => $enabled,
                'stripe.supported_currencies' => $supported,
            ],
            static::PAYPAL => [
                'paypal.id' => $provider,
                'paypal.mode' => $mode,
                "paypal.{$mode}.client_id" => $get('client_id'),
                "paypal.{$mode}.client_secret" => $get('client_secret'),
                'paypal.notify_url' => $data['webhook_url'] ?? null,
                'paypal.enabled' => $enabled,
                'paypal.supported_currencies' => $supported,
            ],
            static::RAZORPAY => [
                'razorpay.id' => $provider,
                'razorpay.key_id' => $get('key_id'),
                'razorpay.key_secret' => $get('key_secret'),
                'razorpay.enabled' => $enabled,
                'razorpay.supported_currencies' => $supported,
            ],
            static::GOCARDLESS => [
                'gocardless.id' => $provider,
                'gocardless.environment' => $mode,
                'gocardless.access_token' => $get('access_token'),
                'gocardless.webhook_secret' => $get('webhook_secret'),
                'gocardless.webhook_url' => $data['webhook_url'] ?? null,
                'gocardless.schemes' => $data['schemes'] ?? [
                    'GB' => 'bacs', 'DE' => 'sepa_core', 'FR' => 'sepa_core', 'ES' => 'sepa_core',
                    'IT' => 'sepa_core', 'NL' => 'sepa_core', 'BE' => 'sepa_core', 'AU' => 'becs',
                    'NZ' => 'becs_nz', 'US' => 'ach', 'CA' => 'pad', 'SE' => 'autogiro',
                ],
                'gocardless.enabled' => $enabled,
                'gocardless.supported_currencies' => $supported,
            ],
            static::KLARNA => [
                'klarna.id' => $provider,
                'klarna.api_key' => $get('api_key'),
                'klarna.api_secret' => $get('api_secret'),
                'klarna.webhook_url' => $data['webhook_url'] ?? null,
                'klarna.test_mode' => $testMode,
                'klarna.enabled' => $enabled,
                'klarna.supported_currencies' => $supported,
            ],
            static::MERCADOPAGO => [
                'mercadopago.id' => $provider,
                'mercadopago.public_key' => $get('public_key'),
                'mercadopago.access_token' => $get('access_token'),
                'mercadopago.webhook_url' => $data['webhook_url'] ?? null,
                'mercadopago.test_mode' => $testMode,
                'mercadopago.enabled' => $enabled,
                'mercadopago.supported_currencies' => $supported,
            ],
            static::PAYSTACK => [
                'paystack.id' => $provider,
                'paystack.public_key' => $get('public_key'),
                'paystack.secret_key' => $get('secret_key'),
                'paystack.webhook_url' => $data['webhook_url'] ?? null,
                'paystack.test_mode' => $testMode,
                'paystack.enabled' => $enabled,
                'paystack.supported_currencies' => $supported,
            ],
            static::XENDIT => [
                'xendit.id' => $provider,
                'xendit.public_key' => $get('public_key'),
                'xendit.secret_key' => $get('secret_key'),
                'xendit.webhook_url' => $data['webhook_url'] ?? null,
                'xendit.test_mode' => $testMode,
                'xendit.enabled' => $enabled,
                'xendit.supported_currencies' => $supported,
            ],
            static::FLUTTERWAVE => [
                'flutterwave.id' => $provider,
                'flutterwave.public_key' => $get('public_key'),
                'flutterwave.secret_key' => $get('secret_key'),
                'flutterwave.encryption_key' => $get('encryption_key'),
                'flutterwave.environment' => $mode,
                'flutterwave.webhook_url' => $data['webhook_url'] ?? null,
                'flutterwave.test_mode' => $testMode,
                'flutterwave.enabled' => $enabled,
                'flutterwave.supported_currencies' => $supported,
            ],
            static::PAYU => [
                'payu.id' => $provider,
                'payu.merchant_key' => $get('merchant_key'),
                'payu.merchant_salt' => $get('merchant_salt'),
                'payu.test_mode' => $testMode,
                'payu.webhook_url' => $data['webhook_url'] ?? null,
                'payu.enabled' => $enabled,
                'payu.supported_currencies' => $supported,
            ],
            static::APPLE_PAY => [
                'apple_pay.id' => $provider,
                'apple_pay.integration_via' => $data['integration_via'] ?? static::STRIPE,
                'apple_pay.enabled' => $enabled,
            ],
            static::GOOGLE_PAY => [
                'google_pay.id' => $provider,
                'google_pay.integration_via' => $data['integration_via'] ?? static::STRIPE,
                'google_pay.enabled' => $enabled,
            ],
            static::WALLET => [
                'wallet.id' => $provider,
                'wallet.enabled' => $enabled,
            ],
            static::MANUAL => [
                'manual.id' => $provider,
                'manual.enabled' => $enabled,
            ],
            default => [],
        };

        if (! empty($mapped)) {
            config($mapped);
        }
    }

    public static function stripe(): ?PaymentMethod
    {
        return static::findProvider(static::STRIPE);
    }

    public static function razorpay(): ?PaymentMethod
    {
        return static::findProvider(static::RAZORPAY);
    }

    public static function paypal(): ?PaymentMethod
    {
        return static::findProvider(static::PAYPAL);
    }

    public static function gocardless(): ?PaymentMethod
    {
        return static::findProvider(static::GOCARDLESS);
    }

    public static function klarna(): ?PaymentMethod
    {
        return static::findProvider(static::KLARNA);
    }

    public static function mercadopago(): ?PaymentMethod
    {
        return static::findProvider(static::MERCADOPAGO);
    }

    public static function paystack(): ?PaymentMethod
    {
        return static::findProvider(static::PAYSTACK);
    }

    public static function xendit(): ?PaymentMethod
    {
        return static::findProvider(static::XENDIT);
    }

    public static function flutterwave(): ?PaymentMethod
    {
        return static::findProvider(static::FLUTTERWAVE);
    }

    public static function payu(): ?PaymentMethod
    {
        return static::findProvider(static::PAYU);
    }

    public static function wallet(): ?PaymentMethod
    {
        return static::findProvider(static::WALLET);
    }

    public static function manual(): ?PaymentMethod
    {
        return static::findProvider(static::MANUAL);
    }

    /**
     * Legacy compatibility: `PaymentProvider::stripeId()` returns the provider
     * slug (previously the database id).
     */
    public static function __callStatic($method, $parameters)
    {
        if (preg_match('/(.+)Id$/', $method, $matches)) {
            $providerMethod = $matches[1];

            return static::$providerMethod()?->id;
        }

        return null;
    }
}
