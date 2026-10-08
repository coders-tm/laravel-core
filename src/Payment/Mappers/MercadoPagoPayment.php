<?php

namespace Coderstm\Payment\Mappers;

use Coderstm\Models\Payment;
use Coderstm\Models\PaymentMethod;
use Coderstm\Payment\PaymentMethodDisplay;
use DateTime;

class MercadoPagoPayment extends AbstractPayment
{
    /**
     * Create from MercadoPago payment or preference response
     *
     * @param  object|array  $response  MercadoPago payment or preference response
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

        $this->transactionId = $response['id'] ?? uniqid('mp_');

        // Store amount and currency from response
        $this->amount = $response['transaction_amount'] ?? 0;
        $this->currency = strtoupper($response['currency_id'] ?? config('app.currency', 'USD'));

        // Determine if this is a payment or preference
        if (isset($response['status'])) {
            // Payment response
            $this->status = match ($response['status']) {
                'approved' => Payment::STATUS_COMPLETED,
                'pending', 'in_process' => Payment::STATUS_PROCESSING,
                'rejected', 'cancelled' => Payment::STATUS_FAILED,
                'refunded', 'charged_back' => Payment::STATUS_CANCELLED,
                default => Payment::STATUS_FAILED,
            };

            if (isset($response['status_detail'])) {
                $this->note = "{$response['status_detail']}";
            }
        } else {
            // Preference response
            $this->status = Payment::STATUS_PROCESSING;
        }

        $this->processedAt = new DateTime;
        $this->metadata = $this->extractMetadata($response);
    }

    /**
     * Extract standardized payment method metadata from MercadoPago response
     */
    protected function extractMetadata($data): array
    {
        // Ensure array format
        if (is_object($data)) {
            $data = json_decode(json_encode($data), true);
        }

        $normalized = [];

        // Extract payment type and method
        $paymentType = $data['payment_type_id'] ?? null;
        $normalized['payment_method_type'] = $paymentType;
        $normalized['payment_method_id'] = $data['payment_method_id'] ?? null;

        // Card details
        if (isset($data['card'])) {
            $card = $data['card'];
            $normalized['card_brand'] = ucfirst($card['id'] ?? 'card');
            $normalized['last_four'] = $card['last_four_digits'] ?? null;
            $normalized['cardholder_name'] = $card['cardholder']['name'] ?? null;
        }

        // Installments
        if (isset($data['installments']) && $data['installments'] > 1) {
            $normalized['installments'] = $data['installments'];
        }

        // Ticket/Boleto method
        if (in_array($paymentType, ['ticket', 'atm'])) {
            $normalized['ticket_method'] = $data['payment_method_id'] ?? null;
        }

        // Build display string
        $normalized['payment_method'] = PaymentMethodDisplay::format($this->paymentMethod->provider, $normalized);

        return array_filter($normalized);
    }
}
