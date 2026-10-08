<?php

namespace Coderstm\Services;

use Illuminate\Contracts\Support\Arrayable;
use Illuminate\Contracts\Support\Jsonable;
use JsonSerializable;

class PaymentMethod implements Arrayable, Jsonable, JsonSerializable
{
    public function __construct(
        public ?string $id = null,
        public ?string $name = null,
        public ?string $label = null,
        public ?string $provider = null,
        public ?string $logo = null,
        public ?string $publicKey = null,
        public ?string $environment = null,
        public ?string $paymentInstructions = null,
        public ?string $additionalDetails = null,
        public array $methods = [],
        public ?string $transactionFee = null,
        public ?string $integrationVia = null,
        public bool $enabled = true,
        public int $order = 99,
        public mixed $credentials = [],
    ) {}

    public static function fromArray(array $data): static
    {
        $provider = $data['provider'] ?? null;

        $publicKey = $data['public_key'] ?? match ($provider) {
            PaymentProvider::STRIPE => $data['key'] ?? null,
            PaymentProvider::PAYPAL => $data['client_id'] ?? null,
            PaymentProvider::RAZORPAY => $data['key_id'] ?? null,
            PaymentProvider::MERCADOPAGO,
            PaymentProvider::PAYSTACK,
            PaymentProvider::XENDIT,
            PaymentProvider::FLUTTERWAVE => $data['public_key'] ?? null,
            default => $data['public_key'] ?? $data['client_id'] ?? $data['key'] ?? null,
        };

        $environment = $data['environment'] ?? $data['mode'] ?? (
            isset($data['test_mode']) ? ($data['test_mode'] ? 'sandbox' : 'live') : null
        );

        return new static(
            id: $data['id'] ?? $provider,
            name: $data['name'] ?? $provider,
            label: $data['label'] ?? $data['name'] ?? $provider,
            provider: $provider,
            logo: $data['logo'] ?? null,
            publicKey: $publicKey,
            environment: $environment,
            paymentInstructions: $data['payment_instructions'] ?? null,
            additionalDetails: $data['additional_details'] ?? null,
            methods: $data['methods'] ?? [],
            transactionFee: $data['transaction_fee'] ?? null,
            integrationVia: $data['integration_via'] ?? null,
            enabled: (bool) ($data['enabled'] ?? true),
            order: (int) ($data['order'] ?? 99),
            credentials: $data['credentials'] ?? [],
        );
    }

    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'label' => $this->label,
            'provider' => $this->provider,
            'logo' => $this->logo,
            'public_key' => $this->publicKey,
            'environment' => $this->environment,
            'payment_instructions' => $this->paymentInstructions,
            'additional_details' => $this->additionalDetails,
            'methods' => $this->methods,
            'transaction_fee' => $this->transactionFee,
            'integration_via' => $this->integrationVia,
            'enabled' => $this->enabled,
            'order' => $this->order,
            'credentials' => $this->credentials,
        ];
    }

    public function toJson($options = 0): string
    {
        return json_encode($this->jsonSerialize(), $options);
    }

    public function only(array $keys): array
    {
        $data = $this->toArray();

        return array_intersect_key($data, array_flip($keys));
    }

    public function jsonSerialize(): mixed
    {
        return $this->toArray();
    }

    /**
     * Apply attribute changes onto the provider config registry.
     */
    public function update(array $attributes = []): static
    {
        $attributes = $this->normalizeAttributes($attributes);

        PaymentProvider::add($this->provider, $attributes);
        PaymentProvider::applyProviderConfig($this->provider);

        return $this->refresh();
    }

    /**
     * Persist the provider config (config-only, no database).
     */
    public function save(array $options = []): bool
    {
        PaymentProvider::add($this->provider, $this->normalizeAttributes([
            'credentials' => $this->credentials,
        ]));
        PaymentProvider::applyProviderConfig($this->provider);

        return true;
    }

    /**
     * Reload the DTO from the registry.
     */
    public function refresh(): static
    {
        $fresh = PaymentProvider::findProvider($this->provider) ?? $this;

        foreach (get_object_vars($fresh) as $key => $value) {
            $this->{$key} = $value;
        }

        return $this;
    }

    /**
     * Get provider credentials as a flat key => value map.
     */
    public function getConfigs(): array
    {
        return collect($this->credentials)->mapWithKeys(function ($item) {
            if (is_array($item) && isset($item['key'])) {
                return [$item['key'] => $item['value'] ?? null];
            }

            return [];
        })->all();
    }

    protected function normalizeAttributes(array $attributes): array
    {
        if (array_key_exists('active', $attributes)) {
            $attributes['enabled'] = (bool) $attributes['active'];
            unset($attributes['active']);
        }

        return $attributes;
    }
}
