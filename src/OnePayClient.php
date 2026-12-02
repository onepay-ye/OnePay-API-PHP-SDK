<?php

namespace OnePay;

use GuzzleHttp\Client;
use GuzzleHttp\Exception\GuzzleException;
use OnePay\Exceptions\AccountVerificationException;
use OnePay\Exceptions\OnePayException;
use OnePay\Support\CaseConverter;

class OnePayClient
{
    private Client $client;
    private string $token;
    private bool $sandbox;
    private bool $camelCaseResponses;
    private bool $requireAccountVerification;

    /** @var array<string,array<string,mixed>> Verified accountInfo per gateway. */
    private array $verifiedAccounts = [];

    /**
     * @param string $token                       JWT Bearer token from the merchant control panel.
     * @param bool   $sandbox                     Use the sandbox base URL.
     * @param array  $guzzleOptions               Extra Guzzle options (merged with the defaults).
     * @param bool   $camelCaseResponses          Normalize response keys to camelCase.
     * @param bool   $requireAccountVerification  Verify `{gateway}/accountinfo` before every
     *                                            operation (mandatory before creating an order).
     *
     * @throws OnePayException
     */
    public function __construct(
        string $token,
        bool $sandbox = false,
        array $guzzleOptions = [],
        bool $camelCaseResponses = true,
        bool $requireAccountVerification = true
    ) {
        if (empty($token)) {
            throw new OnePayException("API Token is required.");
        }

        $this->token = $token;
        $this->sandbox = $sandbox;
        $this->camelCaseResponses = $camelCaseResponses;
        $this->requireAccountVerification = $requireAccountVerification;

        $baseUrl = $this->sandbox
            ? 'https://one-pay.info/api/v2/sandbox/'
            : 'https://one-pay.info/api/v2/';

        $defaultOptions = [
            'base_uri'    => $baseUrl,
            'timeout'     => 30,
            'http_errors' => false,
            'headers'     => [
                'Authorization' => 'Bearer ' . $this->token,
                'Content-Type'  => 'application/json',
                'Accept'        => 'application/json',
                'User-Agent'    => 'ONEPAY/1.0'
            ]
        ];

        $this->client = new Client(array_replace_recursive($defaultOptions, $guzzleOptions));
    }

    /**
     * Enable or disable camelCase normalization of API response keys.
     */
    public function useCamelCaseResponses(bool $enabled = true): self
    {
        $this->camelCaseResponses = $enabled;

        return $this;
    }

    /**
     * Enable or disable the mandatory account verification step.
     *
     * Verification is enabled by default: every order is preceded by
     * `GET /{gateway}/accountinfo` so the merchant credentials, the API status and
     * the payment methods enabled in the control panel are validated first.
     */
    public function requireAccountVerification(bool $enabled = true): self
    {
        $this->requireAccountVerification = $enabled;

        return $this;
    }

    public function isAccountVerificationRequired(): bool
    {
        return $this->requireAccountVerification;
    }

    public function isSandbox(): bool
    {
        return $this->sandbox;
    }

    /**
     * Forget a cached verification (or all of them) so the next call re-checks
     * the account against OnePay.
     */
    public function resetAccountVerification(?string $gateway = null): self
    {
        if ($gateway === null) {
            $this->verifiedAccounts = [];
        } else {
            unset($this->verifiedAccounts[trim($gateway)]);
        }

        return $this;
    }

    /**
     * @param bool|null $camelCase Overrides the client-wide response casing
     *                             setting for this single request.
     *
     * @throws OnePayException
     */
    private function request(string $method, string $endpoint, ?array $data = null, ?bool $camelCase = null): array
    {
        $options = [];
        if ($data !== null) {
            // Payloads are sent exactly as documented by the OnePay REST API.
            $options['json'] = $data;
        }

        try {
            $response = $this->client->request($method, ltrim($endpoint, '/'), $options);
            $statusCode = $response->getStatusCode();
            $bodyRaw = (string)$response->getBody();
            $decoded = json_decode($bodyRaw, true);

            $normalize = $camelCase ?? $this->camelCaseResponses;

            if ($normalize && is_array($decoded)) {
                $decoded = CaseConverter::toCamelCase($decoded);
            }

            return [
                'success' => $statusCode >= 200 && $statusCode < 300,
                'status'  => $statusCode,
                'data'    => $decoded ?? $bodyRaw,
                'headers' => $response->getHeaders()
            ];
        } catch (GuzzleException $e) {
            throw new OnePayException("HTTP Request failed: " . $e->getMessage(), $e->getCode(), $e);
        }
    }

    // 0. Get Account Info (the mandatory verification endpoint)
    public function getAccountInfo(string $gateway): array
    {
        return $this->request('GET', urlencode($gateway) . '/accountinfo');
    }

    /**
     * Mandatory verification before creating an order.
     *
     * Calls `GET /{gateway}/accountinfo` once per gateway and returns the camelCase
     * `accountInfo` block: credentials, `apiStatus`, `environment`, `currencyId`
     * and the `paymentsMethod` list enabled in the merchant control panel.
     *
     * @return array<string,mixed>
     *
     * @throws AccountVerificationException
     */
    public function verifyAccount(string $gateway): array
    {
        $gateway = trim($gateway);

        if ($gateway === '') {
            throw new AccountVerificationException(
                'gatewayRequired',
                'Account verification requires a gateway (for example "cashpay").'
            );
        }

        if (isset($this->verifiedAccounts[$gateway])) {
            return $this->verifiedAccounts[$gateway];
        }

        try {
            $response = $this->getAccountInfo($gateway);
        } catch (OnePayException $e) {
            throw new AccountVerificationException(
                'connectionFailed',
                sprintf('Could not connect to OnePay accountinfo for "%s": %s', $gateway, $e->getMessage()),
                0,
                $e
            );
        }

        if (empty($response['success'])) {
            throw new AccountVerificationException(
                'httpError',
                sprintf(
                    'Could not reach OnePay accountinfo for "%s" (HTTP %s).',
                    $gateway,
                    $response['status'] ?? 'unknown'
                ),
                (int)($response['status'] ?? 0)
            );
        }

        $data = $response['data'] ?? null;
        $entry = is_array($data) ? ($data['success'][0] ?? null) : null;
        $accountInfo = is_array($entry) ? ($entry['accountInfo'] ?? null) : null;

        if (!is_array($accountInfo) || $accountInfo === []) {
            throw new AccountVerificationException(
                'invalidResponse',
                sprintf('OnePay returned an unexpected accountinfo payload for "%s".', $gateway)
            );
        }

        if (isset($accountInfo['apiStatus']) && !$accountInfo['apiStatus']) {
            throw new AccountVerificationException(
                'apiDisabled',
                'The OnePay API is disabled for this merchant account. Enable it in the control panel.'
            );
        }

        if (isset($entry['status']) && !$entry['status']) {
            throw new AccountVerificationException(
                'accountInactive',
                'The OnePay merchant account is not active for this gateway.'
            );
        }

        $this->verifiedAccounts[$gateway] = $accountInfo;

        return $accountInfo;
    }

    /**
     * Check whether the credentials work and OnePay is reachable, without throwing.
     */
    public function isConnected(string $gateway): bool
    {
        try {
            $this->verifyAccount($gateway);

            return true;
        } catch (OnePayException $e) {
            return false;
        }
    }

    /**
     * Payment methods enabled in the merchant control panel for this gateway.
     *
     * @return string[]
     *
     * @throws AccountVerificationException
     */
    public function getAvailablePaymentMethods(string $gateway): array
    {
        $accountInfo = $this->verifyAccount($gateway);
        $methods = $accountInfo['paymentsMethod'] ?? $accountInfo['paymentsMethods'] ?? [];

        if (!is_array($methods)) {
            return [];
        }

        return array_values(array_filter($methods, 'is_string'));
    }

    /**
     * Whether a payment method is enabled for the merchant account.
     *
     * @throws AccountVerificationException
     */
    public function supportsPaymentMethod(string $gateway, string $paymentMethod): bool
    {
        return in_array($paymentMethod, $this->getAvailablePaymentMethods($gateway), true);
    }

    /**
     * Cached accountInfo for an already verified gateway, or null.
     *
     * @return array<string,mixed>|null
     */
    public function getVerifiedAccount(string $gateway): ?array
    {
        return $this->verifiedAccounts[trim($gateway)] ?? null;
    }

    // 1. Create Order

    /**
     * @throws OnePayException
     * @throws AccountVerificationException
     */
    public function createOrder(array $payload): array
    {
        $gateway = $payload['payment_name'] ?? null;

        if ($this->requireAccountVerification) {
            if (!is_string($gateway) || $gateway === '') {
                throw new AccountVerificationException(
                    'paymentNameRequired',
                    'Account verification requires the "payment_name" field in the order payload.'
                );
            }

            $accountInfo = $this->verifyAccount($gateway);
            $methods = $accountInfo['paymentsMethod'] ?? $accountInfo['paymentsMethods'] ?? [];

            if (is_array($methods) && $methods !== [] && !in_array($gateway, $methods, true)) {
                throw new AccountVerificationException(
                    'paymentMethodNotAvailable',
                    sprintf(
                        'Payment method "%s" is not enabled for this merchant account. Available: %s.',
                        $gateway,
                        implode(', ', array_filter($methods, 'is_string'))
                    )
                );
            }
        }

        return $this->request('POST', 'createorder', $payload);
    }

    // 2. Check Order Status

    /**
     * @throws OnePayException
     * @throws AccountVerificationException
     */
    public function checkOrder(array $payload): array
    {
        $gateway = $payload['payment_name'] ?? null;

        if ($this->requireAccountVerification && is_string($gateway) && $gateway !== '') {
            $this->verifyAccount($gateway);
        }

        return $this->request('POST', 'checkorder', $payload);
    }

    // 3. List Invoices by Payer Email
    /**
     * @throws OnePayException
     * @throws AccountVerificationException
     */
    public function getInvoiceList(string $gateway, string $payerEmail): array
    {
        if ($this->requireAccountVerification) {
            $this->verifyAccount($gateway);
        }

        return $this->request('GET', urlencode($gateway) . '/invoice/list/' . urlencode($payerEmail));
    }

    // 4. Get a single Invoice by request ID / order ID
    /**
     * @throws OnePayException
     * @throws AccountVerificationException
     */
    public function getInvoiceById(string $gateway, string $requestIdRes): array
    {
        if ($this->requireAccountVerification) {
            $this->verifyAccount($gateway);
        }

        return $this->request('GET', urlencode($gateway) . '/invoice/id/' . urlencode($requestIdRes));
    }

    /**
     * 5. Get the available payment methods (gateways).
     *
     * Payload (`{"token": "<merchant token>"}`) and response are returned exactly
     * as OnePay defines them — no casing normalisation.
     */
    /**
     * @throws OnePayException
     * @throws AccountVerificationException
     */
    public function getPaymentMethods(?string $merchantToken = null): array
    {
        return $this->request('POST', 'payment-methods', $this->tokenPayload($merchantToken), false);
    }

    /**
     * 6. Get currencies and exchange rates.
     *
     * Payload (`{"token": "<merchant token>"}`) and response are returned exactly
     * as OnePay defines them — no casing normalisation.
     * @throws OnePayException
     */
    public function getCurrencies(?string $merchantToken = null): array
    {
        return $this->request('POST', 'currencies', $this->tokenPayload($merchantToken), false);
    }

    /**
     * payment-methods and currencies expect the merchant token in the JSON body.
     */
    private function tokenPayload(?string $merchantToken): array
    {
        return $merchantToken === null || $merchantToken === ''
            ? []
            : ['token' => $merchantToken];
    }
}
