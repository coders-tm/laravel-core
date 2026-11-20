<?php

declare(strict_types=1);

namespace Tests\Feature\Payment;

use Coderstm\Exceptions\PaymentException;
use Coderstm\Models\Payment;
use Coderstm\Payment\Payable;
use Coderstm\Payment\Processor;
use Coderstm\Payment\Processors\MyFatoorahProcessor;
use Coderstm\Services\PaymentProvider;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\ConfiguresPaymentProviders;
use Tests\TestCase;

class MyFatoorahProcessorTest extends TestCase
{
    use ConfiguresPaymentProviders;

    protected function setUp(): void
    {
        parent::setUp();

        $this->configureProvider('myfatoorah', [
            'api_key' => 'test_api_key_123',
            'test_mode' => true,
            'webhook_secret' => 'test_secret_123',
            'country_iso' => 'KWT',
        ]);
    }

    #[Test]
    public function it_resolves_myfatoorah_processor_via_factory(): void
    {
        $this->assertTrue(Processor::isSupported('myfatoorah'));

        $processor = Processor::make('myfatoorah');
        $this->assertInstanceOf(MyFatoorahProcessor::class, $processor);
        $this->assertSame(PaymentProvider::MYFATOORAH, $processor->getProvider());
    }

    #[Test]
    public function it_lists_supported_currencies(): void
    {
        $processor = Processor::make('myfatoorah');
        $currencies = $processor->supportedCurrencies();

        $this->assertContains('KWD', $currencies);
        $this->assertContains('SAR', $currencies);
        $this->assertContains('AED', $currencies);
        $this->assertContains('USD', $currencies);
    }

    #[Test]
    public function it_can_setup_payment_intent(): void
    {
        Http::fake([
            'https://apitest.myfatoorah.com/v2/ExecutePayment' => Http::response([
                'IsSuccess' => true,
                'Message' => 'Success',
                'Data' => [
                    'InvoiceId' => 88812,
                    'PaymentURL' => 'https://demo.myfatoorah.com/checkout/88812',
                    'CustomerReference' => 'state-uuid-test',
                ],
            ], 200),
        ]);

        $processor = Processor::make('myfatoorah');
        $payable = Payable::make([
            'grand_total' => 25.0,
            'customer_email' => 'member@example.com',
            'customer_first_name' => 'John',
            'customer_last_name' => 'Doe',
            'customer_phone' => '96512345678',
            'billing_address' => [
                'country_code' => 'KW',
                'country' => 'Kuwait',
            ],
        ]);

        $request = Request::create('/payment/setup-intent', 'POST', [
            'provider' => 'myfatoorah',
            'return_url' => 'https://nitrofit28.com/dashboard',
        ]);

        $response = $processor->setupPaymentIntent($request, $payable);

        $this->assertTrue($response['success']);
        $this->assertSame('https://demo.myfatoorah.com/checkout/88812', $response['checkout_url']);
        $this->assertSame('88812', $response['invoice_id']);
        $this->assertNotNull($response['state_id']);

        $payment = Payment::where('uuid', $response['state_id'])->first();
        $this->assertNotNull($payment);
        $this->assertSame(Payment::STATUS_PENDING, $payment->status);
        $this->assertSame('88812', $payment->transaction_id);
    }

    #[Test]
    public function it_can_confirm_paid_payment(): void
    {
        Http::fake([
            'https://apitest.myfatoorah.com/v2/GetPaymentStatus' => Http::response([
                'IsSuccess' => true,
                'Message' => 'Success',
                'Data' => [
                    'InvoiceId' => 88812,
                    'InvoiceStatus' => 'Paid',
                    'InvoiceValue' => 25.0,
                    'InvoiceTransactions' => [
                        [
                            'TransactionId' => 'TXN-88812',
                            'PaymentId' => '1002024888',
                            'TransactionStatus' => 'Succss',
                            'PaymentGateway' => 'KNET',
                            'PaidCurrency' => 'KWD',
                            'PaidCurrencyValue' => '25.000',
                            'CardNumber' => '512345******8888',
                        ],
                    ],
                ],
            ], 200),
        ]);

        $processor = Processor::make('myfatoorah');
        $payable = Payable::make(['grand_total' => 25.0]);

        $request = Request::create('/payment/confirm', 'POST', [
            'paymentId' => '1002024888',
            'provider' => 'myfatoorah',
        ]);

        $result = $processor->confirmPayment($request, $payable);

        $this->assertTrue($result->isSuccess());
        $this->assertSame('1002024888', $result->getTransactionId());
        $this->assertSame('success', $result->getStatus());
        $this->assertSame(Payment::STATUS_COMPLETED, $result->getPaymentData()->getStatus());
        $this->assertSame('KNET', $result->getPaymentData()->cardBrand);
    }

    #[Test]
    public function it_throws_exception_when_confirming_unpaid_payment(): void
    {
        Http::fake([
            'https://apitest.myfatoorah.com/v2/GetPaymentStatus' => Http::response([
                'IsSuccess' => true,
                'Message' => 'Success',
                'Data' => [
                    'InvoiceId' => 88812,
                    'InvoiceStatus' => 'Failed',
                ],
            ], 200),
        ]);

        $processor = Processor::make('myfatoorah');
        $payable = Payable::make(['grand_total' => 25.0]);

        $request = Request::create('/payment/confirm', 'POST', [
            'paymentId' => '1002024888',
            'provider' => 'myfatoorah',
        ]);

        $this->expectException(PaymentException::class);
        $this->expectExceptionMessage('MyFatoorah payment verification failed with status: Failed');

        $processor->confirmPayment($request, $payable);
    }

    #[Test]
    public function it_handles_success_callback_and_updates_payment(): void
    {
        $payment = Payment::create([
            'provider' => 'myfatoorah',
            'transaction_id' => '88812',
            'amount' => 25.0,
            'status' => Payment::STATUS_PENDING,
        ]);

        Http::fake([
            'https://apitest.myfatoorah.com/v2/GetPaymentStatus' => Http::response([
                'IsSuccess' => true,
                'Message' => 'Success',
                'Data' => [
                    'InvoiceId' => 88812,
                    'InvoiceStatus' => 'Paid',
                    'InvoiceValue' => 25.0,
                    'InvoiceTransactions' => [
                        [
                            'TransactionId' => 'TXN-88812',
                            'PaymentId' => '1002024888',
                            'TransactionStatus' => 'Succss',
                            'PaymentGateway' => 'KNET',
                            'PaidCurrency' => 'KWD',
                            'PaidCurrencyValue' => '25.000',
                        ],
                    ],
                ],
            ], 200),
        ]);

        $processor = Processor::make('myfatoorah');
        $request = Request::create('/myfatoorah/success', 'GET', [
            'state' => $payment->uuid,
            'paymentId' => '1002024888',
        ]);

        $callbackResult = $processor->handleSuccessCallback($request);

        $this->assertSame('MyFatoorah payment completed successfully!', $callbackResult->getMessage());
        $this->assertSame(Payment::STATUS_COMPLETED, $payment->fresh()->status);
        $this->assertSame('1002024888', $payment->fresh()->transaction_id);
    }

    #[Test]
    public function it_handles_cancel_callback(): void
    {
        $payment = Payment::create([
            'provider' => 'myfatoorah',
            'transaction_id' => '88812',
            'amount' => 25.0,
            'status' => Payment::STATUS_PENDING,
        ]);

        $processor = Processor::make('myfatoorah');
        $request = Request::create('/myfatoorah/cancel', 'GET', [
            'state' => $payment->uuid,
            'error' => 'Cancelled by customer',
        ]);

        $result = $processor->handleCancelCallback($request);

        $this->assertSame('MyFatoorah payment was cancelled.', $result->getMessage());
        $this->assertSame(Payment::STATUS_FAILED, $payment->fresh()->status);
        $this->assertStringContainsString('Cancelled by customer', (string) $payment->fresh()->note);
    }

    #[Test]
    public function it_supports_and_executes_refunds(): void
    {
        $processor = Processor::make('myfatoorah');
        $this->assertTrue($processor->supportsRefund());

        $payment = Payment::create([
            'provider' => 'myfatoorah',
            'transaction_id' => '1002024888',
            'amount' => 30.0,
            'currency' => 'KWD',
            'status' => Payment::STATUS_COMPLETED,
            'metadata' => [
                'payment_id' => '1002024888',
                'invoice_id' => '88812',
            ],
        ]);

        Http::fake([
            'https://apitest.myfatoorah.com/v2/MakeRefund' => Http::response([
                'IsSuccess' => true,
                'Message' => 'Refund processed',
                'Data' => [
                    'RefundId' => 9991,
                    'RefundReference' => 'RF-9991',
                    'Amount' => 15.0,
                ],
            ], 200),
        ]);

        $refundResult = $processor->refund($payment, 15.0, 'Partial return');

        $this->assertTrue($refundResult->isSuccess());
        $this->assertSame('9991', $refundResult->getRefundId());
        $this->assertSame(15.0, $refundResult->getAmount());
    }
}
