<?php

declare(strict_types=1);

namespace Tests\Feature\Payment;

use Coderstm\Coderstm;
use Coderstm\Events\Shop\PaymentFailed;
use Coderstm\Events\Shop\PaymentSuccessful;
use Coderstm\Http\Controllers\Webhook\MyFatoorahController;
use Coderstm\Models\Payment;
use Coderstm\Models\Shop\Order;
use Coderstm\Services\PaymentProvider;
use Database\Seeders\NotificationSeeder;
use Illuminate\Support\Facades\Event;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\ConfiguresPaymentProviders;
use Tests\TestCase;

class MyFatoorahWebhookTest extends TestCase
{
    use ConfiguresPaymentProviders;

    protected string $webhookSecret = 'mf_webhook_secret_key_9988';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(NotificationSeeder::class);

        $this->configureProvider('myfatoorah', [
            'api_key' => 'token_test_123',
            'test_mode' => true,
            'webhook_secret' => $this->webhookSecret,
            'country_iso' => 'KWT',
        ]);
    }

    protected function defineRoutes($router)
    {
        $router->post('api/myfatoorah/webhook', [MyFatoorahController::class, 'handleWebhook'])->name('myfatoorah.webhook');
    }

    #[Test]
    public function it_successfully_processes_paid_webhook_and_updates_order_and_payment(): void
    {
        Event::fake([PaymentSuccessful::class]);

        $order = Order::factory()->create([
            'status' => 'pending',
            'payment_status' => 'pending',
            'grand_total' => 25.0,
        ]);

        $payment = Payment::create([
            'paymentable_type' => $order->getMorphClass(),
            'paymentable_id' => $order->id,
            'provider' => PaymentProvider::MYFATOORAH,
            'transaction_id' => '998877',
            'amount' => 25.0,
            'status' => Payment::STATUS_PENDING,
            'metadata' => [
                'invoice_id' => '998877',
            ],
        ]);

        $eventData = [
            'InvoiceId' => 998877,
            'InvoiceStatus' => 'Paid',
            'UserDefinedField' => $payment->uuid,
            'CustomerReference' => $order->key,
            'Transaction' => [
                'TransactionId' => 'TXN-998877',
                'PaymentId' => '10020249988',
                'TransactionStatus' => 'Succss',
                'PaymentGateway' => 'KNET',
                'PaidCurrency' => 'KWD',
                'PaidCurrencyValue' => '25.000',
                'CardNumber' => '512345******1111',
            ],
        ];

        $payload = [
            'Event' => 'PAYMENT_STATUS_CHANGED',
            'DateTime' => '2026-11-20 12:00:00',
            'CountryIsoCode' => 'KWT',
            'Data' => $eventData,
        ];

        $jsonPayload = json_encode($payload);
        $signature = Coderstm::myfatoorah()->calculateV2Signature($eventData, $this->webhookSecret);

        $response = $this->call(
            'POST',
            'api/myfatoorah/webhook',
            [],
            [],
            [],
            [
                'HTTP_CONTENT_TYPE' => 'application/json',
                'HTTP_MYFATOORAH_SIGNATURE' => $signature,
            ],
            $jsonPayload
        );

        $response->assertStatus(200);
        $response->assertJson([
            'status' => 'success',
            'message' => 'Webhook Handled',
        ]);

        // Verify Payment updated
        $this->assertSame(Payment::STATUS_COMPLETED, $payment->fresh()->status);
        $this->assertSame('10020249988', $payment->fresh()->transaction_id);

        // Verify Order updated
        $this->assertSame('paid', $order->fresh()->payment_status);

        Event::assertDispatched(PaymentSuccessful::class, function ($event) use ($order) {
            return $event->order->id === $order->id;
        });
    }

    #[Test]
    public function it_handles_failed_webhook_and_marks_payment_failed(): void
    {
        Event::fake([PaymentFailed::class]);

        $order = Order::factory()->create([
            'status' => 'pending',
            'payment_status' => 'pending',
            'grand_total' => 20.0,
        ]);

        $payment = Payment::create([
            'paymentable_type' => $order->getMorphClass(),
            'paymentable_id' => $order->id,
            'provider' => PaymentProvider::MYFATOORAH,
            'transaction_id' => '555111',
            'amount' => 20.0,
            'status' => Payment::STATUS_PENDING,
            'metadata' => [
                'invoice_id' => '555111',
            ],
        ]);

        $eventData = [
            'InvoiceId' => 555111,
            'InvoiceStatus' => 'Failed',
            'UserDefinedField' => $payment->uuid,
            'CustomerReference' => $order->key,
            'Transaction' => [
                'TransactionId' => 'TXN-555111',
                'PaymentId' => '1002024555',
                'TransactionStatus' => 'Failed',
                'PaymentGateway' => 'KNET',
            ],
        ];

        $payload = [
            'Event' => 'PAYMENT_STATUS_CHANGED',
            'Data' => $eventData,
        ];

        $jsonPayload = json_encode($payload);
        $signature = Coderstm::myfatoorah()->calculateV2Signature($eventData, $this->webhookSecret);

        $response = $this->call(
            'POST',
            'api/myfatoorah/webhook',
            [],
            [],
            [],
            [
                'HTTP_CONTENT_TYPE' => 'application/json',
                'HTTP_MYFATOORAH_SIGNATURE' => $signature,
            ],
            $jsonPayload
        );

        $response->assertStatus(200);

        $this->assertSame(Payment::STATUS_FAILED, $payment->fresh()->status);
        $this->assertStringContainsString('Failed', (string) $payment->fresh()->note);

        Event::assertDispatched(PaymentFailed::class, function ($event) use ($order) {
            return $event->order->id === $order->id;
        });
    }

    #[Test]
    public function it_rejects_webhook_with_missing_signature(): void
    {
        $response = $this->call(
            'POST',
            'api/myfatoorah/webhook',
            [],
            [],
            [],
            ['HTTP_CONTENT_TYPE' => 'application/json'],
            json_encode(['Event' => 'TEST'])
        );

        $response->assertStatus(401);
        $this->assertStringContainsString('Missing signature', (string) $response->getContent());
    }

    #[Test]
    public function it_rejects_webhook_with_invalid_signature(): void
    {
        $response = $this->call(
            'POST',
            'api/myfatoorah/webhook',
            [],
            [],
            [],
            [
                'HTTP_CONTENT_TYPE' => 'application/json',
                'HTTP_MYFATOORAH_SIGNATURE' => 'forged_or_invalid_signature',
            ],
            json_encode([
                'Event' => 'PAYMENT_STATUS_CHANGED',
                'Data' => ['InvoiceId' => 12345],
            ])
        );

        $response->assertStatus(401);
        $this->assertStringContainsString('signature verification failed', (string) $response->getContent());
    }
}
