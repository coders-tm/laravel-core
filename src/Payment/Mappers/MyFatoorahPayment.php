<?php

declare(strict_types=1);

namespace Coderstm\Payment\Mappers;

use Coderstm\Models\Payment;
use Coderstm\Payment\PaymentMethodDisplay;
use Coderstm\Services\PaymentProvider;
use DateTime;

class MyFatoorahPayment extends AbstractPayment
{
    public string $type = 'card';

    public ?string $cardBrand = 'MyFatoorah';

    public ?string $cardLastFour = null;

    public ?string $paymentGateway = null;

    public ?string $invoiceId = null;

    public ?string $paymentId = null;

    /**
     * @param  array<string, mixed>  $response  Invoice or transaction payload
     */
    public function __construct(array $response, ?string $provider = null)
    {
        $this->paymentMethod = $provider ?? PaymentProvider::MYFATOORAH;

        // Transaction can be nested under InvoiceTransactions or Transaction (webhook) or be the root array
        $transaction = $response['InvoiceTransactions'][0]
            ?? $response['Transaction']
            ?? (isset($response['TransactionId']) || isset($response['PaymentId']) ? $response : []);

        $this->invoiceId = isset($response['InvoiceId']) ? (string) $response['InvoiceId'] : null;
        $this->paymentId = isset($transaction['PaymentId'])
            ? (string) $transaction['PaymentId']
            : (isset($response['PaymentId']) ? (string) $response['PaymentId'] : null);

        $this->transactionId = $this->paymentId
            ?? (isset($transaction['TransactionId']) ? (string) $transaction['TransactionId'] : null)
            ?? $this->invoiceId
            ?? '';

        $rawAmount = $transaction['TranscationValue']
            ?? $transaction['TransactionValue']
            ?? $response['InvoiceValue']
            ?? 0;
        $this->amount = (float) $rawAmount;

        $this->currency = (string) (
            $transaction['Currency']
            ?? $transaction['PaidCurrency']
            ?? $response['DisplayCurrencyIso']
            ?? 'KWD'
        );

        // Status resolution
        $invoiceStatus = strtolower((string) ($response['InvoiceStatus'] ?? ''));
        $transactionStatus = strtolower((string) ($transaction['TransactionStatus'] ?? ''));

        $this->status = match (true) {
            $invoiceStatus === 'paid' || $transactionStatus === 'succss' || $transactionStatus === 'success' => Payment::STATUS_COMPLETED,
            $invoiceStatus === 'pending' || $transactionStatus === 'pending' => Payment::STATUS_PROCESSING,
            default => Payment::STATUS_FAILED,
        };

        $rawDate = $transaction['TransactionDate']
            ?? $response['CreatedDate']
            ?? $response['DateTime']
            ?? null;

        try {
            $this->processedAt = $rawDate ? new DateTime((string) $rawDate) : new DateTime;
        } catch (\Throwable) {
            $this->processedAt = new DateTime;
        }

        // Method & Card branding
        $gateway = (string) ($transaction['PaymentGateway'] ?? $response['PaymentGateway'] ?? '');
        $this->paymentGateway = $gateway ?: null;

        $cardNumber = (string) ($transaction['CardNumber'] ?? $response['CardNumber'] ?? '');
        if (! empty($cardNumber)) {
            $cleaned = preg_replace('/[^0-9]/', '', $cardNumber);
            $this->cardLastFour = strlen($cleaned) >= 4 ? substr($cleaned, -4) : $cardNumber;
        }

        if (stripos($gateway, 'knet') !== false) {
            $this->type = 'knet';
            $this->cardBrand = 'KNET';
        } elseif (stripos($gateway, 'apple') !== false) {
            $this->type = 'apple_pay';
            $this->cardBrand = 'Apple Pay';
        } elseif (stripos($gateway, 'visa') !== false) {
            $this->type = 'card';
            $this->cardBrand = 'Visa';
        } elseif (stripos($gateway, 'master') !== false) {
            $this->type = 'card';
            $this->cardBrand = 'Mastercard';
        } elseif (stripos($gateway, 'mada') !== false) {
            $this->type = 'card';
            $this->cardBrand = 'Mada';
        } else {
            $this->cardBrand = $gateway ?: 'MyFatoorah';
        }

        $this->metadata = $this->extractMetadata($response);
    }

    protected function extractMetadata($response): array
    {
        $transaction = $response['InvoiceTransactions'][0]
            ?? $response['Transaction']
            ?? (isset($response['TransactionId']) || isset($response['PaymentId']) ? $response : []);

        $normalized = [
            'payment_method_type' => 'myfatoorah',
            'payment_gateway' => $this->paymentGateway,
            'invoice_id' => $this->invoiceId,
            'payment_id' => $this->paymentId,
            'transaction_id' => $this->transactionId,
            'reference_id' => $transaction['ReferenceId'] ?? null,
            'track_id' => $transaction['TrackId'] ?? null,
            'authorization_id' => $transaction['AuthorizationId'] ?? null,
            'card_number' => $transaction['CardNumber'] ?? null,
            'last_four' => $this->cardLastFour,
            'card_brand' => $this->cardBrand,
            'paid_currency' => $transaction['PaidCurrency'] ?? $this->currency,
            'paid_currency_value' => $transaction['PaidCurrencyValue'] ?? $this->amount,
            'customer_service_charge' => $transaction['CustomerServiceCharge'] ?? null,
            'due_value' => $transaction['DueValue'] ?? null,
        ];

        $normalized['payment_method'] = PaymentMethodDisplay::format(
            PaymentProvider::MYFATOORAH,
            $normalized
        );

        return array_filter($normalized, fn ($v) => $v !== null);
    }
}
