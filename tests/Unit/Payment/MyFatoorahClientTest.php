<?php

declare(strict_types=1);

namespace Tests\Unit\Payment;

use Coderstm\Services\Payment\MyFatoorahClient;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Tests\BaseTestCase;

class MyFatoorahClientTest extends BaseTestCase
{
    protected string $apiKey = 'test_token_1234567890';

    protected string $webhookSecret = 'test_webhook_secret_key_abc123';

    protected function getClient(array $overrides = []): MyFatoorahClient
    {
        return new MyFatoorahClient(array_merge([
            'api_key' => $this->apiKey,
            'test_mode' => true,
            'webhook_secret' => $this->webhookSecret,
            'country_iso' => 'KWT',
        ], $overrides));
    }

    #[Test]
    public function it_configures_correct_base_url_for_sandbox_and_live(): void
    {
        $sandboxClient = new MyFatoorahClient(['test_mode' => true]);
        $this->assertSame('https://apitest.myfatoorah.com', $sandboxClient->getBaseUrl());
        $this->assertTrue($sandboxClient->isTestMode());

        $liveClient = new MyFatoorahClient(['test_mode' => false]);
        $this->assertSame('https://api.myfatoorah.com', $liveClient->getBaseUrl());
        $this->assertFalse($liveClient->isTestMode());

        $customClient = new MyFatoorahClient(['base_url' => 'https://custom.myfatoorah.com/']);
        $this->assertSame('https://custom.myfatoorah.com', $customClient->getBaseUrl());
    }

    #[Test]
    public function it_throws_exception_when_api_key_is_missing(): void
    {
        $client = new MyFatoorahClient(['api_key' => '']);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('MyFatoorah API key/token is not configured.');

        $client->initiatePayment(10.0, 'KWD');
    }

    #[Test]
    public function it_can_initiate_payment(): void
    {
        Http::fake([
            'https://apitest.myfatoorah.com/v2/InitiatePayment' => Http::response([
                'IsSuccess' => true,
                'Message' => 'Invoice Initiated',
                'Data' => [
                    'PaymentMethods' => [
                        ['PaymentMethodId' => 1, 'PaymentMethodEn' => 'KNET'],
                        ['PaymentMethodId' => 2, 'PaymentMethodEn' => 'VISA/MASTER'],
                    ],
                ],
            ], 200),
        ]);

        $client = $this->getClient();
        $response = $client->initiatePayment(25.5, 'KWD');

        $this->assertTrue($response['IsSuccess']);
        $this->assertCount(2, $response['Data']['PaymentMethods']);

        Http::assertSent(function ($request) {
            return $request->url() === 'https://apitest.myfatoorah.com/v2/InitiatePayment'
                && $request->hasHeader('Authorization', "Bearer {$this->apiKey}")
                && $request['InvoiceAmount'] === 25.5
                && $request['CurrencyIso'] === 'KWD';
        });
    }

    #[Test]
    public function it_can_execute_payment_and_return_checkout_url(): void
    {
        Http::fake([
            'https://apitest.myfatoorah.com/v2/ExecutePayment' => Http::response([
                'IsSuccess' => true,
                'Message' => 'Success',
                'Data' => [
                    'InvoiceId' => 98765,
                    'IsDirectPayment' => false,
                    'PaymentURL' => 'https://demo.myfatoorah.com/En/KWT/PayInvoice/Checkout?invoiceKey=demo_key',
                    'CustomerReference' => 'ORD-101',
                    'UserDefinedField' => 'state-uuid-123',
                ],
            ], 200),
        ]);

        $client = $this->getClient();
        $response = $client->executePayment([
            'PaymentMethodId' => 0,
            'CustomerName' => 'Dipak Sarkar',
            'DisplayCurrencyIso' => 'KWD',
            'InvoiceValue' => 15.0,
            'CallBackUrl' => 'https://app.test/payment/success',
            'ErrorUrl' => 'https://app.test/payment/cancel',
        ]);

        $this->assertTrue($response['IsSuccess']);
        $this->assertSame(98765, $response['Data']['InvoiceId']);
        $this->assertSame('https://demo.myfatoorah.com/En/KWT/PayInvoice/Checkout?invoiceKey=demo_key', $response['Data']['PaymentURL']);
    }

    #[Test]
    public function it_can_send_payment_link(): void
    {
        Http::fake([
            'https://apitest.myfatoorah.com/v2/SendPayment' => Http::response([
                'IsSuccess' => true,
                'Message' => 'Invoice Created',
                'Data' => [
                    'InvoiceId' => 54321,
                    'InvoiceURL' => 'https://demo.myfatoorah.com/invoice/54321',
                    'CustomerReference' => 'REF-54321',
                ],
            ], 200),
        ]);

        $client = $this->getClient();
        $response = $client->sendPayment([
            'CustomerName' => 'John Doe',
            'NotificationOption' => 'LNK',
            'InvoiceValue' => 50.0,
            'CallBackUrl' => 'https://app.test/success',
            'ErrorUrl' => 'https://app.test/cancel',
        ]);

        $this->assertTrue($response['IsSuccess']);
        $this->assertSame(54321, $response['Data']['InvoiceId']);
        $this->assertSame('https://demo.myfatoorah.com/invoice/54321', $response['Data']['InvoiceURL']);
    }

    #[Test]
    public function it_can_get_payment_status(): void
    {
        Http::fake([
            'https://apitest.myfatoorah.com/v2/GetPaymentStatus' => Http::response([
                'IsSuccess' => true,
                'Message' => 'Success',
                'Data' => [
                    'InvoiceId' => 12345,
                    'InvoiceStatus' => 'Paid',
                    'InvoiceValue' => 10.0,
                    'CustomerReference' => 'REF-123',
                    'InvoiceTransactions' => [
                        [
                            'TransactionId' => 'TXN-999',
                            'PaymentId' => '100202401',
                            'TransactionStatus' => 'Succss',
                            'PaymentGateway' => 'KNET',
                            'PaidCurrency' => 'KWD',
                            'PaidCurrencyValue' => '10.000',
                            'CardNumber' => '512345******1234',
                        ],
                    ],
                ],
            ], 200),
        ]);

        $client = $this->getClient();
        $response = $client->getPaymentStatus('100202401', 'PaymentId');

        $this->assertTrue($response['IsSuccess']);
        $this->assertSame('Paid', $response['Data']['InvoiceStatus']);
        $this->assertSame('Succss', $response['Data']['InvoiceTransactions'][0]['TransactionStatus']);
    }

    #[Test]
    public function it_can_make_refund(): void
    {
        Http::fake([
            'https://apitest.myfatoorah.com/v2/MakeRefund' => Http::response([
                'IsSuccess' => true,
                'Message' => 'Refund processed',
                'Data' => [
                    'RefundId' => 777,
                    'RefundReference' => 'RF-777',
                    'Amount' => 10.0,
                ],
            ], 200),
        ]);

        $client = $this->getClient();
        $response = $client->makeRefund([
            'Key' => '100202401',
            'KeyType' => 'PaymentId',
            'Amount' => 10.0,
            'CurrencyIso' => 'KWD',
            'Comment' => 'Requested by member',
        ]);

        $this->assertTrue($response['IsSuccess']);
        $this->assertSame(777, $response['Data']['RefundId']);
    }

    #[Test]
    public function it_throws_runtime_exception_on_api_error_payload(): void
    {
        Http::fake([
            'https://apitest.myfatoorah.com/v2/ExecutePayment' => Http::response([
                'IsSuccess' => false,
                'Message' => 'Invalid currency provided',
                'ValidationErrors' => [
                    ['Name' => 'DisplayCurrencyIso', 'Error' => 'Currency is not supported'],
                ],
            ], 200),
        ]);

        $client = $this->getClient();

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('MyFatoorah API error: Invalid currency provided');

        $client->executePayment(['InvoiceValue' => 10]);
    }

    #[Test]
    public function it_throws_runtime_exception_on_http_error_response(): void
    {
        Http::fake([
            'https://apitest.myfatoorah.com/v2/GetPaymentStatus' => Http::response([
                'Message' => 'Unauthorized or expired token',
            ], 401),
        ]);

        $client = $this->getClient();

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('MyFatoorah API HTTP error (401): Unauthorized or expired token');

        $client->getPaymentStatus('invalid_key');
    }

    #[Test]
    public function it_verifies_valid_webhook_signatures_and_rejects_invalid(): void
    {
        $client = $this->getClient();

        $data = [
            'InvoiceId' => 6409988,
            'InvoiceStatus' => 'PAID',
            'Transaction' => [
                'Status' => 'SUCCESS',
                'PaymentId' => '07076409988323998875',
            ],
            'CustomerReference' => 'asdqwd-f13sdf-fasjkz',
        ];

        $payload = [
            'Event' => 'PAYMENT_STATUS_CHANGED',
            'Data' => $data,
        ];

        $validSignature = $client->calculateV2Signature($data, $this->webhookSecret);

        $this->assertTrue($client->verifyWebhookSignature(json_encode($payload), $validSignature));
        $this->assertTrue($client->verifyWebhookSignature($payload, $validSignature));

        // Invalid signature
        $this->assertFalse($client->verifyWebhookSignature(json_encode($payload), 'invalid_signature_xyz'));

        // Tampered payload
        $tampered = $payload;
        $tampered['Data']['InvoiceStatus'] = 'FAILED';
        $this->assertFalse($client->verifyWebhookSignature(json_encode($tampered), $validSignature));

        // Empty secret or signature
        $this->assertFalse($client->verifyWebhookSignature($payload, ''));
        $this->assertFalse($client->verifyWebhookSignature($payload, $validSignature, ''));
    }
}
