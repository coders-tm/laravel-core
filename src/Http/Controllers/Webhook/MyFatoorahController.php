<?php

declare(strict_types=1);

namespace Coderstm\Http\Controllers\Webhook;

use Coderstm\Coderstm;
use Coderstm\Events\Shop\PaymentFailed;
use Coderstm\Events\Shop\PaymentSuccessful;
use Coderstm\Models\Payment;
use Coderstm\Models\Shop\Order;
use Coderstm\Payment\Mappers\MyFatoorahPayment;
use Coderstm\Services\PaymentProvider;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Log;

class MyFatoorahController extends Controller
{
    /**
     * Handle incoming MyFatoorah webhook notifications.
     */
    public function handleWebhook(Request $request): Response|JsonResponse
    {
        $payload = $request->getContent();
        $signature = $request->header('MyFatoorah-Signature') ?? $request->header('myfatoorah-signature');

        if (empty($signature)) {
            Log::warning('MyFatoorah webhook rejected: Missing MyFatoorah-Signature header.');

            return response('Missing signature header', 401);
        }

        $myfatoorah = Coderstm::myfatoorah();
        $secret = config('myfatoorah.webhook_secret') ?? $myfatoorah->getWebhookSecret();

        if (empty($secret)) {
            Log::warning('MyFatoorah webhook rejected: Webhook secret is not configured.');

            return response('Webhook secret not configured', 401);
        }

        if (! $myfatoorah->verifyWebhookSignature($payload, (string) $signature, $secret)) {
            Log::warning('MyFatoorah webhook rejected: Signature verification failed.');

            return response('Webhook signature verification failed', 401);
        }

        $data = json_decode($payload, true);
        if (! is_array($data)) {
            return response('Invalid JSON payload', 400);
        }

        try {
            $this->processEvent($data);

            return response()->json([
                'status' => 'success',
                'message' => 'Webhook Handled',
            ], 200);
        } catch (\Throwable $e) {
            Log::error('MyFatoorah webhook processing error: '.$e->getMessage(), [
                'error' => $e->getMessage(),
                'payload' => $data,
            ]);

            return response('Webhook processing error: '.$e->getMessage(), 500);
        }
    }

    /**
     * Process parsed webhook payload.
     *
     * @param  array<string, mixed>  $data
     */
    protected function processEvent(array $data): void
    {
        $eventData = $data['Data'] ?? $data['data'] ?? $data;
        if (! is_array($eventData)) {
            return;
        }

        $invoiceId = isset($eventData['InvoiceId']) ? (string) $eventData['InvoiceId'] : null;
        $customerRef = $eventData['CustomerReference'] ?? $eventData['Invoice.ExternalIdentifier'] ?? null;
        $userDefinedField = $eventData['UserDefinedField'] ?? null;

        // Locate corresponding payment
        $payment = null;
        if ($userDefinedField) {
            $payment = Payment::where('uuid', (string) $userDefinedField)->first();
        }

        if (! $payment && $customerRef) {
            $payment = Payment::where('uuid', (string) $customerRef)->first();
        }

        if (! $payment && $invoiceId) {
            $payment = Payment::where('transaction_id', $invoiceId)
                ->orWhere('metadata->invoice_id', $invoiceId)
                ->first();
        }

        // Locate corresponding order
        $order = null;
        if ($payment && $payment->paymentable instanceof Order) {
            $order = $payment->paymentable;
        } elseif ($customerRef) {
            $order = Order::where('key', (string) $customerRef)->first();
        }

        $invoiceStatus = strtolower((string) ($eventData['InvoiceStatus'] ?? ''));
        $transaction = $eventData['Transaction'] ?? $eventData['InvoiceTransactions'][0] ?? [];
        $txnStatus = is_array($transaction) ? strtolower((string) ($transaction['TransactionStatus'] ?? '')) : '';

        $isPaid = $invoiceStatus === 'paid' || $txnStatus === 'succss' || $txnStatus === 'success';

        $paymentData = new MyFatoorahPayment($eventData, PaymentProvider::MYFATOORAH);

        if ($isPaid) {
            if ($payment) {
                $payment->updateFromPaymentData($paymentData);
            }

            if ($order && $order->payment_status !== 'paid') {
                $order->markAsPaid($paymentData, [
                    'amount' => $paymentData->getAmount() ?: $order->grand_total,
                ]);

                PaymentSuccessful::dispatch($order, $payment);
            }
        } else {
            $reason = $eventData['InvoiceStatus'] ?? 'Payment failed or expired';
            if ($payment && $payment->status !== Payment::STATUS_COMPLETED) {
                $payment->markAsFailed($reason);
            }

            if ($order && $order->payment_status !== 'paid') {
                PaymentFailed::dispatch($order, $payment, $reason);
            }
        }
    }
}
