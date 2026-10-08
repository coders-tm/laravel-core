<?php

namespace Tests\Concerns;

use Coderstm\Services\PaymentProvider;

/**
 * Configure payment providers through the config registry instead of creating
 * database rows. Tests must never persist payment method records.
 */
trait ConfiguresPaymentProviders
{
    /**
     * Enable/configure a payment provider for the current test.
     */
    protected function configureProvider(string $provider, array $config = []): void
    {
        PaymentProvider::add($provider, array_merge([
            'enabled' => true,
            'test_mode' => true,
        ], $config));

        PaymentProvider::applyProviderConfig($provider);
    }

    /**
     * Disable a payment provider for the current test.
     */
    protected function disableProvider(string $provider): void
    {
        PaymentProvider::add($provider, ['enabled' => false]);

        PaymentProvider::applyProviderConfig($provider);
    }
}
