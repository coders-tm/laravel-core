<?php

namespace Tests\Feature\Payment;

use Coderstm\Models\Payment;
use Coderstm\Services\PaymentProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class PaymentGatewayMethodAccessorTest extends TestCase
{
    #[Test]
    public function it_rebuilds_the_display_string_from_metadata_instead_of_the_stored_string()
    {
        $method = PaymentProvider::create([
            'name' => 'Stripe',
            'provider' => PaymentProvider::STRIPE,
            'active' => true,
        ]);

        $payment = Payment::create([
            'provider' => $method->provider,
            'transaction_id' => 'txn_rebuild_1',
            'amount' => 100,
            'status' => Payment::STATUS_COMPLETED,
            'metadata' => [
                'payment_method_type' => 'card',
                'card_brand' => 'Mastercard',
                'last_four' => '9999',
                'payment_method' => 'STALE HARDCODED FORMAT',
            ],
        ]);

        $this->assertSame('Mastercard •••• 9999', $payment->gateway_payment_method);
    }

    #[Test]
    public function it_falls_back_to_the_legacy_stored_string_for_unknown_providers()
    {
        $method = PaymentProvider::create([
            'name' => 'Wallet',
            'provider' => PaymentProvider::WALLET,
            'active' => true,
        ]);

        $payment = Payment::create([
            'provider' => $method->provider,
            'transaction_id' => 'txn_rebuild_2',
            'amount' => 100,
            'status' => Payment::STATUS_COMPLETED,
            'metadata' => [
                'payment_method' => 'Legacy Card',
            ],
        ]);

        $this->assertSame('Legacy Card', $payment->gateway_payment_method);
    }

    #[Test]
    public function it_falls_back_to_the_payment_method_name_when_metadata_is_empty()
    {
        $method = PaymentProvider::create([
            'name' => 'My Wallet',
            'provider' => PaymentProvider::WALLET,
            'active' => true,
        ]);

        $payment = Payment::create([
            'provider' => $method->provider,
            'transaction_id' => 'txn_rebuild_3',
            'amount' => 100,
            'status' => Payment::STATUS_COMPLETED,
            'metadata' => [],
        ]);

        $this->assertSame('My Wallet', $payment->gateway_payment_method);
    }
}
