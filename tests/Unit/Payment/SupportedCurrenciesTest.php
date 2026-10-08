<?php

namespace Tests\Unit\Payment;

use Coderstm\Payment\Processors\FlutterwaveProcessor;
use Coderstm\Payment\Processors\KlarnaProcessor;
use Coderstm\Payment\Processors\ManualProcessor;
use Coderstm\Payment\Processors\MercadoPagoProcessor;
use Coderstm\Payment\Processors\PaypalProcessor;
use Coderstm\Payment\Processors\PaystackProcessor;
use Coderstm\Payment\Processors\RazorpayProcessor;
use Coderstm\Payment\Processors\StripeProcessor;
use Coderstm\Payment\Processors\WalletProcessor;
use Coderstm\Payment\Processors\XenditProcessor;
use Coderstm\Services\PaymentProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\BaseTestCase;

class SupportedCurrenciesTest extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Supported currencies are defined per processor; ensure the providers
        // are configured in the registry (no database records required).
        foreach ([
            PaymentProvider::STRIPE,
            PaymentProvider::PAYPAL,
            PaymentProvider::RAZORPAY,
            PaymentProvider::MANUAL,
            PaymentProvider::FLUTTERWAVE,
            PaymentProvider::KLARNA,
            PaymentProvider::XENDIT,
            PaymentProvider::PAYSTACK,
            PaymentProvider::MERCADOPAGO,
            PaymentProvider::WALLET,
        ] as $provider) {
            PaymentProvider::add($provider, ['enabled' => true]);
        }
    }

    #[Test]
    public function stripe_processor_has_supported_currencies()
    {

        $processor = new StripeProcessor;
        $this->assertNotEmpty($processor->supportedCurrencies());
        $this->assertContains('USD', $processor->supportedCurrencies());
    }

    #[Test]
    public function paypal_processor_has_supported_currencies()
    {
        $processor = new PaypalProcessor;
        $this->assertNotEmpty($processor->supportedCurrencies());
        $this->assertContains('USD', $processor->supportedCurrencies());
    }

    #[Test]
    public function klarna_processor_has_supported_currencies()
    {
        $processor = new KlarnaProcessor;
        $this->assertNotEmpty($processor->supportedCurrencies());
        $this->assertContains('USD', $processor->supportedCurrencies());
    }

    #[Test]
    public function xendit_processor_has_supported_currencies()
    {
        $processor = new XenditProcessor;
        $this->assertNotEmpty($processor->supportedCurrencies());
        $this->assertContains('IDR', $processor->supportedCurrencies());
    }

    #[Test]
    public function paystack_processor_has_supported_currencies()
    {
        $processor = new PaystackProcessor;
        $this->assertNotEmpty($processor->supportedCurrencies());
        $this->assertContains('NGN', $processor->supportedCurrencies());
    }

    #[Test]
    public function razorpay_processor_has_supported_currencies()
    {
        $processor = new RazorpayProcessor;
        $this->assertNotEmpty($processor->supportedCurrencies());
        $this->assertContains('INR', $processor->supportedCurrencies());
    }

    #[Test]
    public function flutterwave_processor_has_supported_currencies()
    {
        $processor = new FlutterwaveProcessor;
        $this->assertNotEmpty($processor->supportedCurrencies());
        $this->assertContains('NGN', $processor->supportedCurrencies());
    }

    #[Test]
    public function mercadopago_processor_has_supported_currencies()
    {
        $processor = new MercadoPagoProcessor;
        $this->assertNotEmpty($processor->supportedCurrencies());
        $this->assertContains('BRL', $processor->supportedCurrencies());
    }

    #[Test]
    public function manual_processor_supports_all_currencies()
    {
        $processor = new ManualProcessor;
        $this->assertEmpty($processor->supportedCurrencies());
    }

    #[Test]
    public function wallet_processor_supports_all_currencies()
    {
        $processor = new WalletProcessor;
        $this->assertEmpty($processor->supportedCurrencies());
    }
}
