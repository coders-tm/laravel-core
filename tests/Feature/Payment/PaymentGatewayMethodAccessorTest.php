<?php

namespace Tests\Feature\Payment;

use Coderstm\Models\Payment;
use Coderstm\Models\PaymentMethod;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class PaymentGatewayMethodAccessorTest extends TestCase
{
    #[Test]
    public function it_rebuilds_the_display_string_from_metadata_instead_of_the_stored_string()
    {
        $method = PaymentMethod::create([
            'name' => 'Stripe',
            'provider' => PaymentMethod::STRIPE,
            'active' => true,
        ]);

        $payment = Payment::create([
            'payment_method_id' => $method->id,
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
        $method = PaymentMethod::create([
            'name' => 'Wallet',
            'provider' => PaymentMethod::WALLET,
            'active' => true,
        ]);

        $payment = Payment::create([
            'payment_method_id' => $method->id,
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
        $method = PaymentMethod::create([
            'name' => 'My Wallet',
            'provider' => PaymentMethod::WALLET,
            'active' => true,
        ]);

        $payment = Payment::create([
            'payment_method_id' => $method->id,
            'transaction_id' => 'txn_rebuild_3',
            'amount' => 100,
            'status' => Payment::STATUS_COMPLETED,
            'metadata' => [],
        ]);

        $this->assertSame('My Wallet', $payment->gateway_payment_method);
    }
}
