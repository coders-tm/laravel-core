<?php

declare(strict_types=1);

namespace Coderstm\Services\Payment;

use Illuminate\Support\Facades\Http;
use InvalidArgumentException;
use RuntimeException;

class MyFatoorahClient
{
    protected string $apiKey;

    protected bool $isTest;

    protected string $baseUrl;

    protected ?string $webhookSecret;

    protected string $countryIso;

    public function __construct(array $config = [])
    {
        $this->apiKey = (string) ($config['api_key'] ?? $config['token'] ?? config('myfatoorah.api_key', ''));
        $this->isTest = (bool) ($config['test_mode'] ?? config('myfatoorah.test_mode', true));
        $this->webhookSecret = isset($config['webhook_secret']) ? (string) $config['webhook_secret'] : config('myfatoorah.webhook_secret');
        $this->countryIso = (string) ($config['country_iso'] ?? config('myfatoorah.country_iso', 'KWT'));

        $defaultBase = $this->isTest
            ? 'https://apitest.myfatoorah.com'
            : 'https://api.myfatoorah.com';

        $this->baseUrl = rtrim((string) ($config['base_url'] ?? config('myfatoorah.base_url', $defaultBase)), '/');
    }

    public function getApiKey(): string
    {
        return $this->apiKey;
    }

    public function isTestMode(): bool
    {
        return $this->isTest;
    }

    public function getBaseUrl(): string
    {
        return $this->baseUrl;
    }

    public function getWebhookSecret(): ?string
    {
        return $this->webhookSecret;
    }

    public function getCountryIso(): string
    {
        return $this->countryIso;
    }

    /**
     * Call MyFatoorah API endpoint via POST.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     *
     * @throws RuntimeException
     */
    public function post(string $endpoint, array $data = []): array
    {
        if (empty($this->apiKey)) {
            throw new InvalidArgumentException('MyFatoorah API key/token is not configured.');
        }

        $url = "{$this->baseUrl}/".ltrim($endpoint, '/');

        $response = Http::withToken($this->apiKey)
            ->withHeaders([
                'Content-Type' => 'application/json',
                'Accept' => 'application/json',
            ])
            ->timeout(30)
            ->post($url, $data);

        if (! $response->successful()) {
            $errorMessage = $response->json('Message')
                ?? $response->json('message')
                ?? $response->body()
                ?? 'Unknown MyFatoorah API error';

            throw new RuntimeException("MyFatoorah API HTTP error ({$response->status()}): {$errorMessage}", $response->status());
        }

        $json = $response->json();

        if (! is_array($json)) {
            throw new RuntimeException('MyFatoorah returned an invalid non-JSON response.');
        }

        if (array_key_exists('IsSuccess', $json) && ! $json['IsSuccess']) {
            $message = $json['Message'] ?? 'MyFatoorah API operation failed.';
            $validation = ! empty($json['ValidationErrors']) ? ' '.json_encode($json['ValidationErrors']) : '';

            throw new RuntimeException("MyFatoorah API error: {$message}{$validation}");
        }

        return $json;
    }

    /**
     * Initiate payment to retrieve available payment methods and invoice currencies.
     *
     * @return array<string, mixed>
     */
    public function initiatePayment(float $invoiceAmount, string $currencyIso = 'KWD'): array
    {
        return $this->post('v2/InitiatePayment', [
            'InvoiceAmount' => $invoiceAmount,
            'CurrencyIso' => strtoupper($currencyIso),
        ]);
    }

    /**
     * Execute payment and obtain direct redirect checkout URL (PaymentURL).
     *
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     */
    public function executePayment(array $params): array
    {
        return $this->post('v2/ExecutePayment', $params);
    }

    /**
     * Send payment / create invoice link (InvoiceURL).
     *
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     */
    public function sendPayment(array $params): array
    {
        return $this->post('v2/SendPayment', $params);
    }

    /**
     * Get payment transaction and invoice status.
     *
     * @param  string  $key  PaymentId, InvoiceId, or CustomerReference
     * @param  string  $keyType  'PaymentId' | 'InvoiceId' | 'CustomerReference'
     * @return array<string, mixed>
     */
    public function getPaymentStatus(string $key, string $keyType = 'PaymentId'): array
    {
        return $this->post('v2/GetPaymentStatus', [
            'Key' => $key,
            'KeyType' => $keyType,
        ]);
    }

    /**
     * Process partial or full refund for a payment.
     *
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     */
    public function makeRefund(array $params): array
    {
        return $this->post('v2/MakeRefund', $params);
    }

    /**
     * Verify incoming MyFatoorah webhook signature.
     *
     * Supports MyFatoorah Webhook V2 (PAYMENT_STATUS_CHANGED / TransactionsStatusChanged)
     * ordered properties specification and fallback property map verification.
     *
     * @param  string|array<string, mixed>  $payload
     */
    public function verifyWebhookSignature(string|array $payload, string $signature, ?string $secret = null): bool
    {
        $secretKey = $secret ?? $this->webhookSecret;

        if (empty($signature) || empty($secretKey)) {
            return false;
        }

        $decoded = is_string($payload) ? json_decode($payload, true) : $payload;

        if (! is_array($decoded)) {
            return false;
        }

        $data = $decoded['Data'] ?? $decoded['data'] ?? $decoded;

        if (! is_array($data)) {
            return false;
        }

        // 1. Try MyFatoorah V2 official ordered specification:
        // Invoice.Id, Invoice.Status, Transaction.Status, Transaction.PaymentId, Invoice.ExternalIdentifier
        $v2Expected = $this->calculateV2Signature($data, $secretKey);
        if (hash_equals($v2Expected, $signature)) {
            return true;
        }

        // 2. Try alphabetical key=value signature for flat/nested structures
        $alphaExpected = $this->calculateAlphabeticalSignature($data, $secretKey);
        if (hash_equals($alphaExpected, $signature)) {
            return true;
        }

        // 3. Fallback: raw payload HMAC check
        if (is_string($payload)) {
            $rawExpected = base64_encode(hash_hmac('sha256', $payload, $secretKey, true));
            if (hash_equals($rawExpected, $signature)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Calculate signature according to MyFatoorah V2 ordered properties standard.
     *
     * @param  array<string, mixed>  $data
     */
    public function calculateV2Signature(array $data, string $secretKey): string
    {
        $invoiceId = $data['InvoiceId'] ?? $data['Invoice.Id'] ?? $data['invoice_id'] ?? '';
        $invoiceStatus = $data['InvoiceStatus'] ?? $data['Invoice.Status'] ?? $data['invoice_status'] ?? '';

        $transaction = $data['Transaction'] ?? $data['InvoiceTransactions'][0] ?? [];
        $txnStatus = is_array($transaction)
            ? ($transaction['TransactionStatus'] ?? $transaction['Status'] ?? $data['Transaction.Status'] ?? '')
            : ($data['Transaction.Status'] ?? '');
        $paymentId = is_array($transaction)
            ? ($transaction['PaymentId'] ?? $data['Transaction.PaymentId'] ?? '')
            : ($data['Transaction.PaymentId'] ?? $data['PaymentId'] ?? '');

        $externalId = $data['CustomerReference']
            ?? $data['Invoice.ExternalIdentifier']
            ?? $data['UserDefinedField']
            ?? $data['external_identifier']
            ?? '';

        $orderedString = sprintf(
            'Invoice.Id=%s,Invoice.Status=%s,Transaction.Status=%s,Transaction.PaymentId=%s,Invoice.ExternalIdentifier=%s',
            $invoiceId,
            $invoiceStatus,
            $txnStatus,
            $paymentId,
            $externalId
        );

        return base64_encode(hash_hmac('sha256', $orderedString, $secretKey, true));
    }

    /**
     * Calculate signature by sorting scalar keys alphabetically.
     *
     * @param  array<string, mixed>  $data
     */
    public function calculateAlphabeticalSignature(array $data, string $secretKey): string
    {
        $flattened = [];
        foreach ($data as $key => $value) {
            if (is_scalar($value) || is_null($value)) {
                $flattened[$key] = (string) ($value ?? '');
            }
        }

        ksort($flattened, SORT_STRING);

        $pairs = [];
        foreach ($flattened as $k => $v) {
            $pairs[] = "{$k}={$v}";
        }

        $stringToSign = implode(',', $pairs);

        return base64_encode(hash_hmac('sha256', $stringToSign, $secretKey, true));
    }
}
