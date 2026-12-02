<?php

declare(strict_types=1);

namespace Coderstm\Payment\Processors;

use Coderstm\Coderstm;
use Coderstm\Contracts\PaymentProcessorInterface;
use Coderstm\Exceptions\PaymentException;
use Coderstm\Exceptions\RefundException;
use Coderstm\Models\Payment;
use Coderstm\Payment\CallbackResult;
use Coderstm\Payment\Mappers\MyFatoorahPayment;
use Coderstm\Payment\Payable;
use Coderstm\Payment\PaymentResult;
use Coderstm\Payment\RefundResult;
use Coderstm\Services\PaymentProvider;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class MyFatoorahProcessor extends AbstractPaymentProcessor implements PaymentProcessorInterface
{
    private const SUPPORTED_CURRENCIES = [
        'KWD',
        'SAR',
        'BHD',
        'AED',
        'QAR',
        'OMR',
        'USD',
        'EUR',
        'GBP',
        'JOD',
        'EGP',
    ];

    public function getProvider(): string
    {
        return PaymentProvider::MYFATOORAH;
    }

    public function supportedCurrencies(): array
    {
        return self::SUPPORTED_CURRENCIES;
    }

    public function setupPaymentIntent(Request $request, Payable $payable): array
    {
        $myfatoorah = Coderstm::myfatoorah();

        $currency = strtoupper($payable->getCurrency());
        $amount = $payable->getGatewayAmount();

        $source = $payable->getSource();
        $isModel = $source instanceof Model;

        // Pre-create pending payment to track transaction session
        $payment = Payment::create([
            'paymentable_type' => $isModel ? $source->getMorphClass() : null,
            'paymentable_id' => $isModel ? $payable->getSourceId() : null,
            'provider' => $this->getProvider(),
            'transaction_id' => 'MF_PENDING_' . uniqid(),
            'amount' => $payable->getGrandTotal(),
            'status' => Payment::STATUS_PENDING,
            'note' => 'MyFatoorah payment initiated',
            'metadata' => array_merge($payable->getMetadata(), array_filter([
                'return_url' => $request->input('return_url'),
            ]), [
                'gateway_amount' => number_format($amount, 3, '.', ''),
                'gateway_currency' => $currency,
                'created_at' => now()->toISOString(),
            ]),
        ]);

        $customerName = trim($payable->getCustomerFirstName() . ' ' . $payable->getCustomerLastName());
        if (empty($customerName)) {
            $customerName = 'Valued Customer';
        }

        $email = $payable->getCustomerEmail() ?: 'customer@example.com';
        $rawPhone = $payable->getCustomerPhone() ?: '';
        $digits = preg_replace('/\D+/', '', $rawPhone) ?? '';
        $mobile = strlen($digits) > 11 ? substr($digits, -11) : $digits;

        $successUrl = $this->getSuccessUrl(['state' => $payment->uuid]);
        $errorUrl = $this->getCancelUrl(['state' => $payment->uuid]);

        $paymentMethodId = (int) ($request->input('payment_method_id') ?? $request->input('paymentMethodId') ?? 0);

        $params = [
            'CustomerName' => $customerName,
            'DisplayCurrencyIso' => $currency,
            'CustomerEmail' => $email,
            'InvoiceValue' => $amount,
            'CallBackUrl' => $successUrl,
            'ErrorUrl' => $errorUrl,
            'Language' => 'en',
            'CustomerReference' => $payment->uuid,
            'UserDefinedField' => $payment->uuid,
            'InvoiceItems' => [
                [
                    'ItemName' => substr($payable->getDescription() ?? 'Order Payment', 0, 100),
                    'Quantity' => 1,
                    'UnitPrice' => $amount,
                ],
            ],
        ];

        if ($mobile !== '') {
            $params['CustomerMobile'] = $mobile;
        }

        try {
            if ($paymentMethodId > 0) {
                $executeParams = array_merge($params, [
                    'PaymentMethodId' => $paymentMethodId,
                ]);
                $response = $myfatoorah->executePayment($executeParams);
            } else {
                $sendParams = array_merge($params, [
                    'NotificationOption' => 'LNK',
                ]);
                $response = $myfatoorah->sendPayment($sendParams);
            }
        } catch (\Throwable $e) {
            // If executePayment failed, attempt fallback to sendPayment
            if ($paymentMethodId > 0) {
                try {
                    $sendParams = array_merge($params, [
                        'NotificationOption' => 'LNK',
                    ]);
                    $response = $myfatoorah->sendPayment($sendParams);
                } catch (\Throwable) {
                    $payment->markAsFailed('Failed to create MyFatoorah payment: ' . $e->getMessage());
                    throw $e;
                }
            } else {
                $payment->markAsFailed('Failed to create MyFatoorah payment: ' . $e->getMessage());
                throw $e;
            }
        }

        $data = $response['Data'] ?? [];
        $checkoutUrl = $data['PaymentURL'] ?? $data['InvoiceURL'] ?? null;
        $invoiceId = isset($data['InvoiceId']) ? (string) $data['InvoiceId'] : null;

        if (empty($checkoutUrl)) {
            $payment->markAsFailed('MyFatoorah did not return a valid checkout URL.');
            throw new PaymentException('MyFatoorah did not return a valid checkout URL.');
        }

        $payment->update([
            'transaction_id' => $invoiceId ?? $payment->transaction_id,
            'metadata' => array_merge($payment->metadata ?? [], [
                'invoice_id' => $invoiceId,
                'checkout_url' => $checkoutUrl,
            ]),
        ]);

        return [
            'success' => true,
            'checkout_url' => $checkoutUrl,
            'payment_url' => $checkoutUrl,
            'payment_intent_id' => $invoiceId ?? $payment->uuid,
            'invoice_id' => $invoiceId,
            'state_id' => $payment->uuid,
        ];
    }

    public function confirmPayment(Request $request, Payable $payable): PaymentResult
    {
        try {
            $myfatoorah = Coderstm::myfatoorah();

            $paymentId = $request->input('paymentId')
                ?? $request->input('Id')
                ?? $request->input('payment_id');

            $invoiceId = $request->input('invoiceId')
                ?? $request->input('InvoiceId')
                ?? $request->input('invoice_id');

            if (empty($paymentId) && empty($invoiceId)) {
                return PaymentResult::failed('Missing MyFatoorah paymentId or invoiceId in request.');
            }

            $key = $paymentId ?: (string) $invoiceId;
            $keyType = $paymentId ? 'PaymentId' : 'InvoiceId';

            $statusResponse = $myfatoorah->getPaymentStatus($key, $keyType);
            $data = $statusResponse['Data'] ?? [];

            $invoiceStatus = strtolower((string) ($data['InvoiceStatus'] ?? ''));

            if ($invoiceStatus !== 'paid') {
                return PaymentResult::failed("MyFatoorah payment verification failed with status: {$data['InvoiceStatus']}");
            }

            $paymentData = new MyFatoorahPayment($data, $this->getProvider());

            return PaymentResult::success(
                paymentData: $paymentData,
                transactionId: $paymentData->getTransactionId(),
                status: 'success',
                metadata: [
                    'invoice_id' => $data['InvoiceId'] ?? null,
                ]
            );
        } catch (PaymentException $e) {
            throw $e;
        } catch (\Throwable $e) {
            return PaymentResult::failed($e->getMessage());
        }
    }

    public function handleSuccessCallback(Request $request): CallbackResult
    {
        try {
            $stateId = $request->input('state')
                ?? $request->query('state')
                ?? $request->input('UserDefinedField');

            $payment = null;
            if ($stateId) {
                $payment = Payment::where('uuid', $stateId)->first();
            }

            $paymentId = $request->input('paymentId')
                ?? $request->input('Id')
                ?? $request->input('payment_id');

            $invoiceId = $request->input('invoiceId')
                ?? $request->input('InvoiceId');

            if (! $payment && $invoiceId) {
                $payment = Payment::where('transaction_id', (string) $invoiceId)->first();
            }

            if (! $payment && ! empty($stateId)) {
                return CallbackResult::failed('Payment record not found.');
            }

            if (empty($paymentId) && empty($invoiceId)) {
                return CallbackResult::failed('Missing MyFatoorah payment reference.');
            }

            $myfatoorah = Coderstm::myfatoorah();
            $key = $paymentId ?: (string) $invoiceId;
            $keyType = $paymentId ? 'PaymentId' : 'InvoiceId';

            $response = $myfatoorah->getPaymentStatus($key, $keyType);
            $data = $response['Data'] ?? [];

            if (! $payment) {
                $refUuid = $data['UserDefinedField'] ?? $data['CustomerReference'] ?? null;
                if ($refUuid) {
                    $payment = Payment::where('uuid', $refUuid)->first();
                }
                if (! $payment && ! empty($data['InvoiceId'])) {
                    $payment = Payment::where('transaction_id', (string) $data['InvoiceId'])->first();
                }
            }

            $invoiceStatus = strtolower((string) ($data['InvoiceStatus'] ?? ''));

            if ($invoiceStatus !== 'paid') {
                $message = "Payment status is not paid: {$data['InvoiceStatus']}";
                if ($payment) {
                    $payment->markAsFailed($message);
                }

                return CallbackResult::failed($message);
            }

            $paymentData = new MyFatoorahPayment($data, $this->getProvider());

            if ($payment) {
                $payment->updateFromPaymentData($paymentData);
            }

            return CallbackResult::success(
                message: 'MyFatoorah payment completed successfully!',
                payment: $payment?->fresh()
            );
        } catch (PaymentException $e) {
            throw $e;
        } catch (\Throwable $e) {
            Log::error('MyFatoorah success callback error: ' . $e->getMessage(), [
                'request' => $request->all(),
            ]);

            return CallbackResult::failed('Payment verification failed: ' . $e->getMessage());
        }
    }

    public function handleCancelCallback(Request $request): CallbackResult
    {
        $payment = null;
        try {
            $stateId = $request->input('state')
                ?? $request->query('state')
                ?? $request->input('UserDefinedField');

            if ($stateId) {
                $payment = Payment::where('uuid', $stateId)->first();
                if ($payment) {
                    $errorMessage = $request->input('error') ?? $request->input('Error') ?? 'Payment cancelled by user';
                    $payment->markAsFailed($errorMessage);
                }
            }
        } catch (\Throwable $e) {
            Log::error('MyFatoorah cancel callback error: ' . $e->getMessage());
        }

        return CallbackResult::success(
            message: 'MyFatoorah payment was cancelled.',
            payment: $payment
        );
    }

    public function supportsRefund(): bool
    {
        return true;
    }

    public function refund(Payment $payment, ?float $amount = null, ?string $reason = null): RefundResult
    {
        try {
            $myfatoorah = Coderstm::myfatoorah();

            $meta = $payment->metadata ?? [];
            $paymentId = $meta['payment_id'] ?? null;
            $invoiceId = $meta['invoice_id'] ?? $payment->transaction_id;

            $key = $paymentId ?: (string) $invoiceId;
            $keyType = $paymentId ? 'PaymentId' : 'InvoiceId';

            $refundAmount = $amount ?? (float) ($meta['gateway_amount'] ?? $payment->amount);
            $currency = $payment->currency ?: 'KWD';

            $params = [
                'Key' => $key,
                'KeyType' => $keyType,
                'Amount' => $refundAmount,
                'CurrencyIso' => strtoupper($currency),
                'Comment' => $reason ?? 'Refund processed via Coderstm',
            ];

            $response = $myfatoorah->makeRefund($params);
            $data = $response['Data'] ?? [];

            $refundId = (string) ($data['RefundId'] ?? $data['RefundReference'] ?? uniqid('mf_rf_'));

            return RefundResult::success(
                refundId: $refundId,
                amount: $refundAmount,
                status: 'processed',
                metadata: [
                    'myfatoorah_refund_id' => $refundId,
                    'refund_reference' => $data['RefundReference'] ?? null,
                    'gateway_refund_amount' => $refundAmount,
                    'reason' => $reason,
                ]
            );
        } catch (RefundException $e) {
            throw $e;
        } catch (\Throwable $e) {
            return RefundResult::failed('MyFatoorah refund error: ' . $e->getMessage());
        }
    }
}
