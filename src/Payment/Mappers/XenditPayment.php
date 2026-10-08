<?php

namespace Coderstm\Payment\Mappers;

use Coderstm\Models\Payment;
use Coderstm\Models\PaymentMethod;
use Coderstm\Payment\PaymentMethodDisplay;
use DateTime;

class XenditPayment extends AbstractPayment
{
    /**
     * Create from Xendit invoice or payment response
     *
     * @param  object|array  $response  Xendit invoice, payment, or payment request response
     * @param  PaymentMethod  $paymentMethod  Payment method (required)
     */
    public function __construct($response, PaymentMethod $paymentMethod)
    {
        // Convert to array if object
        if (is_object($response)) {
            $response = json_decode(json_encode($response), true);
        }

        // Set payment method
        $this->paymentMethod = $paymentMethod;

        // Prefer transaction_id over id when available
        $this->transactionId = $response['transaction_id'] ?? $response['id'] ?? uniqid('xendit_');

        // Use the actual gateway amount
        $this->amount = $response['amount'] ?? 0;
        $this->currency = $response['currency'] ?? config('app.currency', 'USD');

        // Map Xendit statuses
        $this->status = match ($response['status'] ?? 'UNKNOWN') {
            'PAID', 'SETTLED', 'SUCCEEDED', 'COMPLETED' => Payment::STATUS_COMPLETED,
            'PENDING', 'PROCESSING' => Payment::STATUS_PROCESSING,
            'FAILED', 'EXPIRED' => Payment::STATUS_FAILED,
            'CANCELLED' => Payment::STATUS_CANCELLED,
            default => Payment::STATUS_FAILED,
        };

        if (isset($response['failure_code'])) {
            $this->note = "{$response['failure_code']}";
        }

        $this->processedAt = new DateTime;
        $this->metadata = $this->extractMetadata($response);
    }

    /**
     * Extract standardized payment method metadata from Xendit response
     */
    protected function extractMetadata($data): array
    {
        // Ensure array format
        if (is_object($data)) {
            $data = json_decode(json_encode($data), true);
        }

        $normalized = [];

        // Extract payment channel (from callback/webhook data)
        $channelCode = $data['channel_code'] ?? null;
        $normalized['channel_code'] = $channelCode;

        // Extract payment_method (from invoice response - CREDIT_CARD, EWALLET, etc.)
        $paymentMethod = $data['payment_method'] ?? null;
        if (is_object($paymentMethod)) {
            $paymentMethod = (string) $paymentMethod;
        }

        // Extract payment_channel (from callback/webhook - more specific like OVO, BNI, etc.)
        $paymentChannel = $data['payment_channel'] ?? null;

        // Credit/Debit Card details (webhook/callback data)
        if (isset($data['credit_card_charge_id']) || $paymentMethod === 'CREDIT_CARD') {
            $normalized['payment_method_type'] = 'card';
            $normalized['card_brand'] = strtoupper($data['card_brand'] ?? 'card');
            if ($maskedNumber = $data['masked_card_number'] ?? null) {
                $normalized['last_four'] = substr($maskedNumber, -4);
            }
        }
        // E-Wallet details (webhook/callback or invoice response)
        elseif (isset($data['ewallet_type']) || $paymentMethod === 'EWALLET' || in_array($channelCode, ['ID_OVO', 'ID_DANA', 'ID_LINKAJA', 'PH_GCASH', 'PH_PAYMAYA'])) {
            $normalized['payment_method_type'] = 'wallet';
            $normalized['wallet_type'] = $data['ewallet_type']
                ?? static::getEwalletFromChannel($channelCode)
                ?? static::getEwalletFromChannel($paymentChannel);
        }
        // Virtual Account details (webhook/callback or invoice response)
        elseif (isset($data['bank_code']) || $paymentMethod === 'BANK_TRANSFER' || $paymentMethod === 'CALLBACK_VIRTUAL_ACCOUNT') {
            $normalized['payment_method_type'] = 'virtual_account';
            $normalized['bank_name'] = static::getBankName($data['bank_code'] ?? $paymentChannel ?? 'UNKNOWN');
        }
        // Retail Outlet details (webhook/callback or invoice response)
        elseif (isset($data['retail_outlet_name']) || $paymentMethod === 'RETAIL_OUTLET') {
            $normalized['payment_method_type'] = 'retail_outlet';
            $normalized['retail_outlet'] = $data['retail_outlet_name'] ?? $paymentChannel ?? 'Retail Outlet';
        }
        // QR Code details (webhook/callback or invoice response)
        elseif (isset($data['qr_string']) || $paymentMethod === 'QR_CODE' || $paymentMethod === 'QRIS') {
            $normalized['payment_method_type'] = 'qr_code';
        }
        // Direct Debit details
        elseif (isset($data['direct_debit_type']) || $paymentMethod === 'DIRECT_DEBIT') {
            $normalized['payment_method_type'] = 'direct_debit';
        }
        // Paylater
        elseif ($paymentMethod === 'PAYLATER') {
            $normalized['payment_method_type'] = 'paylater';
        }

        // Build display string
        $normalized['payment_method'] = PaymentMethodDisplay::format($this->paymentMethod->provider, $normalized);

        return array_filter($normalized);
    }

    /**
     * Get e-wallet type from channel code
     */
    private static function getEwalletFromChannel(?string $channelCode): ?string
    {
        $mapping = [
            'ID_OVO' => 'OVO',
            'ID_DANA' => 'DANA',
            'ID_LINKAJA' => 'LinkAja',
            'PH_GCASH' => 'GCash',
            'PH_PAYMAYA' => 'PayMaya',
        ];

        return $mapping[$channelCode] ?? null;
    }

    /**
     * Get bank name from bank code
     */
    private static function getBankName(string $bankCode): string
    {
        $banks = [
            'BCA' => 'BCA',
            'BNI' => 'BNI',
            'BRI' => 'BRI',
            'MANDIRI' => 'Mandiri',
            'PERMATA' => 'Permata',
            'BSI' => 'BSI',
            'CIMB' => 'CIMB Niaga',
        ];

        return $banks[$bankCode] ?? $bankCode;
    }
}
