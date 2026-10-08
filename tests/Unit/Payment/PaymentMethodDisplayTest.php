<?php

namespace Tests\Unit\Payment;

use Coderstm\Models\PaymentMethod;
use Coderstm\Payment\PaymentMethodDisplay;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\BaseTestCase;

class PaymentMethodDisplayTest extends BaseTestCase
{
    #[Test]
    #[DataProvider('displayStrings')]
    public function it_rebuilds_the_display_string_for_each_provider(?string $provider, array $metadata, string $expected)
    {
        $this->assertSame($expected, PaymentMethodDisplay::format($provider, $metadata));
    }

    public static function displayStrings(): array
    {
        return [
            'stripe card' => [
                PaymentMethod::STRIPE,
                ['payment_method_type' => 'card', 'card_brand' => 'Visa', 'last_four' => '4242'],
                'Visa •••• 4242',
            ],
            'stripe wallet' => [
                PaymentMethod::STRIPE,
                ['wallet_type' => 'apple_pay', 'card_brand' => 'Visa', 'last_four' => '4242'],
                'Apple Pay (Visa •••• 4242)',
            ],
            'stripe bank account' => [
                PaymentMethod::STRIPE,
                ['payment_method_type' => 'us_bank_account', 'bank_name' => 'STRIPE TEST BANK', 'last_four' => '6789'],
                'STRIPE TEST BANK •••• 6789',
            ],
            'payu credit card' => [
                PaymentMethod::PAYU,
                ['mode' => 'CC', 'type' => 'card', 'cardnum' => '1234'],
                'Credit Card (•••• 1234)',
            ],
            'payu net banking' => [
                PaymentMethod::PAYU,
                ['mode' => 'NB', 'bankcode' => 'ICICI'],
                'Net Banking (ICICI)',
            ],
            'payu upi' => [
                PaymentMethod::PAYU,
                ['mode' => 'UPI', 'type' => 'upi', 'vpa' => 'user@upi'],
                'UPI (user@upi)',
            ],
            'razorpay card with issuer' => [
                PaymentMethod::RAZORPAY,
                ['payment_method_type' => 'card', 'card_brand' => 'Visa', 'last_four' => '4242', 'issuer' => 'HDFC Bank'],
                'Visa •••• 4242 (HDFC Bank)',
            ],
            'paystack card with bank' => [
                PaymentMethod::PAYSTACK,
                ['payment_method_type' => 'card', 'card_brand' => 'Visa', 'last_four' => '4081', 'bank_name' => 'TEST BANK'],
                'Visa •••• 4081 (TEST BANK)',
            ],
            'paystack mobile money' => [
                PaymentMethod::PAYSTACK,
                ['payment_method_type' => 'mobile_money', 'mobile_number' => '+233123456789'],
                'Mobile Money (+233123456789)',
            ],
            'paypal venmo' => [
                PaymentMethod::PAYPAL,
                ['payment_method_type' => 'wallet', 'wallet_type' => 'venmo', 'venmo_username' => 'jane'],
                'Venmo (@jane)',
            ],
            'paypal card' => [
                PaymentMethod::PAYPAL,
                ['payment_method_type' => 'card', 'card_brand' => 'Visa', 'last_four' => '1234'],
                'Visa •••• 1234 (via PayPal)',
            ],
            'xendit ewallet' => [
                PaymentMethod::XENDIT,
                ['payment_method_type' => 'wallet', 'wallet_type' => 'ID_OVO'],
                'OVO',
            ],
            'xendit virtual account' => [
                PaymentMethod::XENDIT,
                ['payment_method_type' => 'virtual_account', 'bank_name' => 'BNI'],
                'Virtual Account (BNI)',
            ],
            'klarna pay later' => [
                PaymentMethod::KLARNA,
                ['payment_method_type' => 'klarna', 'klarna_category' => 'pay_later'],
                'Klarna Pay Later',
            ],
            'mercadopago ticket' => [
                PaymentMethod::MERCADOPAGO,
                ['payment_method_type' => 'ticket', 'ticket_method' => 'oxxo'],
                'OXXO',
            ],
            'flutterwave card with issuer' => [
                PaymentMethod::FLUTTERWAVE,
                ['payment_method_type' => 'card', 'card_brand' => 'VISA', 'last_four' => '8381', 'issuer' => 'MASTERCARD'],
                'VISA •••• 8381 (MASTERCARD)',
            ],
            'manual check' => [
                PaymentMethod::MANUAL,
                ['payment_method_type' => 'check', 'check_number' => '123', 'bank_name' => 'Chase'],
                'Check #123 (Chase)',
            ],
        ];
    }

    #[Test]
    public function it_falls_back_to_the_legacy_stored_string_when_metadata_cannot_be_rebuilt()
    {
        $this->assertSame(
            'Legacy Card',
            PaymentMethodDisplay::format(PaymentMethod::WALLET, ['payment_method' => 'Legacy Card'])
        );
    }

    #[Test]
    public function it_falls_back_to_the_provided_name_as_a_last_resort()
    {
        $this->assertSame(
            'My Wallet',
            PaymentMethodDisplay::format(PaymentMethod::WALLET, [], 'My Wallet')
        );
    }

    #[Test]
    public function it_falls_back_to_unknown_when_nothing_is_available()
    {
        $this->assertSame('Unknown', PaymentMethodDisplay::format(null, []));
    }
}
