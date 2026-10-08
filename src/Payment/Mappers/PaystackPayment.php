<?php

namespace Coderstm\Payment\Mappers;

use Coderstm\Models\Payment;
use Coderstm\Models\PaymentMethod;
use Coderstm\Payment\PaymentMethodDisplay;
use DateTime;

class PaystackPayment extends AbstractPayment
{
    /**
     * Create from Paystack transaction or response
     *
     * @param  object|array  $response  Paystack transaction or payment response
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

        $transactionData = $response['data'] ?? $response;
        $this->transactionId = $transactionData['reference'] ?? uniqid('paystack_');

        // Store amount in BASE currency
        // Paystack amount is in kobo, convert back to decimal
        $this->amount = ($transactionData['amount'] ?? 0) / 100;
        $this->currency = strtoupper($transactionData['currency'] ?? config('app.currency', 'USD'));

        // Map Paystack statuses
        $this->status = match ($response['status'] ?? 'unknown') {
            'success', 'successful' => Payment::STATUS_COMPLETED,
            'pending', 'ongoing' => Payment::STATUS_PROCESSING,
            'failed', 'abandoned' => Payment::STATUS_FAILED,
            'cancelled' => Payment::STATUS_CANCELLED,
            default => Payment::STATUS_FAILED,
        };

        if (isset($response['gateway_response'])) {
            $this->note = "{$response['gateway_response']}";
        }

        $this->processedAt = new DateTime;
        $this->metadata = $this->extractMetadata($response);
    }

    /**
     * Extract standardized payment method metadata from Paystack response
     */
    protected function extractMetadata($data): array
    {
        // Ensure array format
        if (is_object($data)) {
            $data = json_decode(json_encode($data), true);
        }

        $normalized = [];

        // Get transaction data
        $transactionData = $data['data'] ?? $data;

        // Extract channel
        $channel = $transactionData['channel'] ?? null;
        $normalized['payment_method_type'] = $channel;

        // Card authorization details
        if (isset($transactionData['authorization'])) {
            $auth = $transactionData['authorization'];
            $normalized['card_brand'] = ucfirst($auth['card_type'] ?? 'card');
            $normalized['last_four'] = $auth['last4'] ?? null;
            $normalized['bank_name'] = $auth['bank'] ?? null;
            $normalized['country'] = $auth['country_code'] ?? null;

            // Reusable authorization
            if (isset($auth['reusable'])) {
                $normalized['reusable'] = $auth['reusable'];
            }
        }

        // Mobile money details
        if ($channel === 'mobile_money' && isset($transactionData['authorization']['mobile_money_number'])) {
            $normalized['wallet_type'] = 'mobile_money';
            $normalized['mobile_number'] = $transactionData['authorization']['mobile_money_number'];
        }

        // Build display string
        $normalized['payment_method'] = PaymentMethodDisplay::format($this->paymentMethod->provider, $normalized);

        return array_filter($normalized);
    }
}
