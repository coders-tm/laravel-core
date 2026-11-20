<?php

namespace Coderstm\Payment;

use Coderstm\Services\PaymentProvider;

/**
 * Single source of truth for building the human-readable payment method
 * display string from a payment's structured metadata.
 *
 * The value is rebuilt at read time so the display format can evolve without
 * rewriting previously stored payments.
 */
class PaymentMethodDisplay
{
    /**
     * Build the human-readable payment method display string.
     *
     * @param  string|null  $provider  Payment provider slug (e.g. PaymentProvider::STRIPE)
     * @param  array  $metadata  Structured payment metadata
     */
    public static function format(?string $provider, array $metadata): string
    {
        $display = match ($provider) {
            PaymentProvider::STRIPE => static::stripe($metadata),
            PaymentProvider::PAYU => static::payu($metadata),
            PaymentProvider::RAZORPAY => static::razorpay($metadata),
            PaymentProvider::PAYSTACK => static::paystack($metadata),
            PaymentProvider::PAYPAL => static::paypal($metadata),
            PaymentProvider::XENDIT => static::xendit($metadata),
            PaymentProvider::KLARNA => static::klarna($metadata),
            PaymentProvider::MERCADOPAGO => static::mercadoPago($metadata),
            PaymentProvider::FLUTTERWAVE => static::flutterwave($metadata),
            PaymentProvider::MYFATOORAH => static::myfatoorah($metadata),
            PaymentProvider::MANUAL => static::manual($metadata),
            default => static::generic($metadata),
        };

        // Fall back to the legacy stored string when the structured metadata
        // is insufficient to rebuild a display string.
        return $display
            ?? ($metadata['payment_method'] ?? null)
            ?? $provider
            ?? __('Unknown');
    }

    protected static function stripe(array $m): ?string
    {
        if (isset($m['wallet_type'], $m['card_brand'], $m['last_four'])) {
            $walletName = ucwords(str_replace('_', ' ', $m['wallet_type']));

            return "{$walletName} ({$m['card_brand']} •••• {$m['last_four']})";
        }

        if (isset($m['card_brand'], $m['last_four'])) {
            return "{$m['card_brand']} •••• {$m['last_four']}";
        }

        if (isset($m['bank_name'], $m['last_four'])) {
            return "{$m['bank_name']} •••• {$m['last_four']}";
        }

        if (($m['payment_method_type'] ?? null) === 'sepa_debit' && isset($m['last_four'])) {
            return "SEPA Direct Debit •••• {$m['last_four']}";
        }

        if (($m['payment_method_type'] ?? null) === 'klarna') {
            return 'Klarna';
        }

        if (($m['payment_method_type'] ?? null) === 'afterpay_clearpay') {
            return 'Afterpay / Clearpay';
        }

        if (($m['payment_method_type'] ?? null) === 'alipay') {
            return 'Alipay';
        }

        if (! empty($m['payment_method_type'])) {
            return ucfirst(str_replace('_', ' ', $m['payment_method_type']));
        }

        return 'Stripe';
    }

    protected static function payu(array $m): ?string
    {
        $mode = strtoupper($m['mode'] ?? '');
        $bank = $m['bankcode'] ?? '';

        $display = match ($mode) {
            'CC' => 'Credit Card',
            'DC' => 'Debit Card',
            'NB' => 'Net Banking'.($bank ? " ({$bank})" : ''),
            'UPI' => 'UPI',
            'CASH' => 'Cash',
            'EMI' => 'EMI',
            default => 'PayU',
        };

        if (($m['type'] ?? null) === 'upi' && ! empty($m['vpa'])) {
            $display .= " ({$m['vpa']})";
        } elseif (! empty($m['cardnum']) && ($m['type'] ?? null) === 'card') {
            $display .= " (•••• {$m['cardnum']})";
        }

        return $display;
    }

    protected static function myfatoorah(array $m): ?string
    {
        $gateway = $m['payment_gateway'] ?? null;
        $lastFour = $m['last_four'] ?? null;
        $brand = $m['card_brand'] ?? $gateway;

        if ($lastFour) {
            $cardName = $brand ?: 'Card';

            return "{$cardName} •••• {$lastFour}";
        }

        if ($gateway) {
            return "MyFatoorah ({$gateway})";
        }

        return 'MyFatoorah';
    }

    protected static function razorpay(array $m): ?string
    {
        $method = $m['payment_method_type'] ?? null;

        if ($method === 'card' && isset($m['card_brand'], $m['last_four'])) {
            $display = "{$m['card_brand']} •••• {$m['last_four']}";
            if (isset($m['issuer'])) {
                $display .= " ({$m['issuer']})";
            }
            if (! empty($m['emi_duration'])) {
                $display .= " - EMI ({$m['emi_duration']} months)";
            }

            return $display;
        }

        if ($method === 'upi' && isset($m['upi_id'])) {
            return "UPI ({$m['upi_id']})";
        }

        if ($method === 'wallet' && isset($m['wallet_type'])) {
            return ucfirst($m['wallet_type']).' Wallet';
        }

        if ($method === 'netbanking' && isset($m['bank_name'])) {
            return "Net Banking ({$m['bank_name']})";
        }

        if ($method) {
            return ucfirst(str_replace('_', ' ', $method));
        }

        return 'Razorpay';
    }

    protected static function paystack(array $m): ?string
    {
        $channel = $m['payment_method_type'] ?? null;

        if ($channel === 'card' && isset($m['card_brand'], $m['last_four'])) {
            $display = "{$m['card_brand']} •••• {$m['last_four']}";
            if (isset($m['bank_name'])) {
                $display .= " ({$m['bank_name']})";
            }

            return $display;
        }

        if ($channel === 'mobile_money') {
            if (isset($m['mobile_number'])) {
                return "Mobile Money ({$m['mobile_number']})";
            }

            return 'Mobile Money';
        }

        if ($channel === 'ussd') {
            return 'USSD'.(isset($m['bank_name']) ? " ({$m['bank_name']})" : '');
        }

        if ($channel === 'bank_transfer') {
            return 'Bank Transfer'.(isset($m['bank_name']) ? " ({$m['bank_name']})" : '');
        }

        if ($channel === 'bank') {
            return 'Bank'.(isset($m['bank_name']) ? " ({$m['bank_name']})" : '');
        }

        if ($channel === 'qr') {
            return 'QR Code';
        }

        if ($channel) {
            return ucfirst(str_replace('_', ' ', $channel));
        }

        return 'Paystack';
    }

    protected static function paypal(array $m): ?string
    {
        if (($m['payment_method_type'] ?? null) === 'card' && isset($m['card_brand'], $m['last_four'])) {
            return "{$m['card_brand']} •••• {$m['last_four']} (via PayPal)";
        }

        if (($m['wallet_type'] ?? null) === 'venmo') {
            return 'Venmo'.(isset($m['venmo_username']) ? " (@{$m['venmo_username']})" : '');
        }

        if (isset($m['payer_email'])) {
            return "PayPal ({$m['payer_email']})";
        }

        return 'PayPal';
    }

    protected static function xendit(array $m): ?string
    {
        $type = $m['payment_method_type'] ?? null;

        if ($type === 'card' && isset($m['card_brand'], $m['last_four'])) {
            return "{$m['card_brand']} •••• {$m['last_four']}";
        }

        if ($type === 'wallet' && isset($m['wallet_type'])) {
            return static::formatEwalletName($m['wallet_type']);
        }

        if ($type === 'virtual_account' && isset($m['bank_name'])) {
            return "Virtual Account ({$m['bank_name']})";
        }

        if ($type === 'retail_outlet' && isset($m['retail_outlet'])) {
            return $m['retail_outlet'];
        }

        if ($type === 'qr_code') {
            return 'QR Code';
        }

        if ($type === 'direct_debit') {
            return 'Direct Debit';
        }

        if ($type === 'paylater') {
            return 'Paylater';
        }

        if ($type) {
            return ucfirst(str_replace('_', ' ', $type));
        }

        return 'Xendit';
    }

    protected static function klarna(array $m): ?string
    {
        $category = $m['klarna_category'] ?? null;

        if ($category) {
            $displayNames = [
                'pay_later' => 'Klarna Pay Later',
                'pay_over_time' => 'Klarna Financing',
                'pay_now' => 'Klarna Pay Now',
                'direct_bank_transfer' => 'Klarna Bank Transfer',
                'direct_debit' => 'Klarna Direct Debit',
            ];

            return $displayNames[$category] ?? 'Klarna - '.ucwords(str_replace('_', ' ', $category));
        }

        return 'Klarna';
    }

    protected static function mercadoPago(array $m): ?string
    {
        $paymentType = $m['payment_method_type'] ?? null;

        if (in_array($paymentType, ['credit_card', 'debit_card']) && isset($m['card_brand'], $m['last_four'])) {
            $display = ucfirst($m['card_brand'])." •••• {$m['last_four']}";

            if (isset($m['installments']) && $m['installments'] > 1) {
                $display .= " ({$m['installments']}x installments)";
            }

            return $display;
        }

        if ($paymentType === 'ticket') {
            return static::getTicketMethodName($m['ticket_method'] ?? null);
        }

        if ($paymentType === 'atm') {
            return 'ATM';
        }

        if ($paymentType === 'bank_transfer') {
            return 'Bank Transfer';
        }

        if ($paymentType === 'digital_wallet' && isset($m['payment_method_id'])) {
            return ucfirst($m['payment_method_id']);
        }

        if ($paymentType) {
            return ucfirst(str_replace('_', ' ', $paymentType));
        }

        return 'Mercado Pago';
    }

    protected static function flutterwave(array $m): ?string
    {
        $paymentType = $m['payment_method_type'] ?? null;

        if ($paymentType === 'card' && isset($m['card_brand'], $m['last_four'])) {
            $display = "{$m['card_brand']} •••• {$m['last_four']}";
            if (isset($m['issuer'])) {
                $display .= " ({$m['issuer']})";
            }

            return $display;
        }

        if (in_array($paymentType, ['mobilemoney', 'mpesa']) && isset($m['mobile_number'])) {
            return ucfirst($paymentType)." ({$m['mobile_number']})";
        }

        if ($paymentType === 'banktransfer' && isset($m['bank_name'])) {
            return "Bank Transfer ({$m['bank_name']})";
        }

        if ($paymentType) {
            return ucfirst(str_replace('_', ' ', $paymentType));
        }

        return 'Flutterwave';
    }

    protected static function manual(array $m): ?string
    {
        $paymentType = $m['payment_method_type'] ?? 'manual';

        if (isset($m['check_number'])) {
            $display = "Check #{$m['check_number']}";
            if (isset($m['bank_name'])) {
                $display .= " ({$m['bank_name']})";
            }

            return $display;
        }

        if (isset($m['bank_reference'])) {
            $display = 'Bank Transfer';
            if (isset($m['bank_name'])) {
                $display .= " ({$m['bank_name']})";
            }
            $display .= " - Ref: {$m['bank_reference']}";

            return $display;
        }

        if ($paymentType === 'cash') {
            return 'Cash Payment';
        }

        if (isset($m['reference_number'])) {
            return ucwords(str_replace('_', ' ', $paymentType))." - Ref: {$m['reference_number']}";
        }

        return ucwords(str_replace('_', ' ', $paymentType));
    }

    /**
     * Generic best-effort builder for providers without dedicated formatting
     * or when the provider is unknown (e.g. the PaymentMethod was deleted).
     */
    protected static function generic(array $m): ?string
    {
        $type = $m['payment_method_type'] ?? null;

        if (isset($m['card_brand'], $m['last_four'])) {
            $display = "{$m['card_brand']} •••• {$m['last_four']}";
            if (isset($m['bank_name'])) {
                $display .= " ({$m['bank_name']})";
            }

            return $display;
        }

        if (isset($m['wallet_type'])) {
            return ucwords(str_replace('_', ' ', $m['wallet_type']));
        }

        if (isset($m['bank_name'])) {
            return "Net Banking ({$m['bank_name']})";
        }

        if (isset($m['upi_id'])) {
            return "UPI ({$m['upi_id']})";
        }

        if ($type) {
            return ucfirst(str_replace('_', ' ', $type));
        }

        return null;
    }

    protected static function getTicketMethodName(?string $methodId): string
    {
        $methods = [
            'oxxo' => 'OXXO',
            'paycash' => 'PayCash',
            'bolbradesco' => 'Boleto Bradesco',
            'pec' => 'PEC',
            'redlink' => 'RedLink',
            'pagofacil' => 'Pago Fácil',
            'rapipago' => 'Rapipago',
        ];

        return $methods[$methodId] ?? 'Cash Voucher';
    }

    protected static function formatEwalletName(string $ewallet): string
    {
        $names = [
            'ID_OVO' => 'OVO',
            'ID_DANA' => 'DANA',
            'ID_LINKAJA' => 'LinkAja',
            'PH_GCASH' => 'GCash',
            'PH_PAYMAYA' => 'PayMaya',
            'OVO' => 'OVO',
            'DANA' => 'DANA',
            'LINKAJA' => 'LinkAja',
        ];

        return $names[$ewallet] ?? ucfirst(strtolower($ewallet));
    }
}
