<?php

namespace OnePay\Handlers;

use OnePay\Exceptions\AccountVerificationException;
use OnePay\Exceptions\OnePayException;
use OnePay\OnePayClient;
use OnePay\Validation\OrderValidator;

class ApiHandler
{
    private OnePayClient $client;

    public function __construct(OnePayClient $client)
    {
        $this->client = $client;
    }

    /**
     * Step 0 — account verification endpoint.
     *
     * Mirrors `GET /{gateway}/accountinfo` exactly: the response proves that the
     * OnePay credentials work and lists the `paymentsMethod` values enabled in
     * the merchant control panel.
     */
    public function handleAccountInfo(string $gateway): array
    {
        if ($gateway === '') {
            return $this->missingParameter('gateway');
        }

        try {
            return $this->client->getAccountInfo($gateway);
        } catch (AccountVerificationException $e) {
            return $this->accountVerificationFailed($e);
        } catch (OnePayException $e) {
            return $this->onePayFailed($e);
        }
    }

    public function handleCreateOrder(array $body): array
    {
        if (!OrderValidator::validateCreateOrder($body, $errors)) {
            return $this->validationFailed($errors);
        }

        try {
            return $this->client->createOrder($body);
        } catch (AccountVerificationException $e) {
            return $this->accountVerificationFailed($e);
        } catch (OnePayException $e) {
            return $this->onePayFailed($e);
        }
    }

    public function handleCheckOrder(array $body): array
    {
        if (!OrderValidator::validateCheckOrder($body, $errors)) {
            return $this->validationFailed($errors);
        }

        try {
            return $this->client->checkOrder($body);
        } catch (AccountVerificationException $e) {
            return $this->accountVerificationFailed($e);
        } catch (OnePayException $e) {
            return $this->onePayFailed($e);
        }
    }

    public function handleInvoiceList(string $gateway, string $payerEmail): array
    {
        if ($gateway === '') {
            return $this->missingParameter('gateway');
        }

        if ($payerEmail === '') {
            return $this->missingParameter('payerEmail');
        }

        try {
            return $this->client->getInvoiceList($gateway, $payerEmail);
        } catch (AccountVerificationException $e) {
            return $this->accountVerificationFailed($e);
        } catch (OnePayException $e) {
            return $this->onePayFailed($e);
        }
    }

    public function handleInvoiceById(string $gateway, string $requestIdRes): array
    {
        if ($gateway === '') {
            return $this->missingParameter('gateway');
        }

        if ($requestIdRes === '') {
            return $this->missingParameter('requestIdRes');
        }

        try {
            return $this->client->getInvoiceById($gateway, $requestIdRes);
        } catch (AccountVerificationException $e) {
            return $this->accountVerificationFailed($e);
        } catch (OnePayException $e) {
            return $this->onePayFailed($e);
        }
    }

    /**
     * `POST /payment-methods` — transport failures are reported as JSON instead
     * of bubbling up as a fatal error.
     */
    public function handlePaymentMethods(array $body = []): array
    {
        try {
            return $this->client->getPaymentMethods($body['token'] ?? null);
        } catch (AccountVerificationException $e) {
            return $this->accountVerificationFailed($e);
        } catch (OnePayException $e) {
            return $this->onePayFailed($e);
        }
    }

    /**
     * `POST /currencies` — transport failures are reported as JSON instead of
     * bubbling up as a fatal error.
     */
    public function handleCurrencies(array $body = []): array
    {
        try {
            return $this->client->getCurrencies($body['token'] ?? null);
        } catch (AccountVerificationException $e) {
            return $this->accountVerificationFailed($e);
        } catch (OnePayException $e) {
            return $this->onePayFailed($e);
        }
    }

    /**
     * Errors produced by the SDK itself (before the request reaches OnePay).
     * The shape mirrors the documented camelCase error envelope.
     */
    private function validationFailed(array $errors): array
    {
        return [
            'success' => false,
            'status'  => 422,
            'body'    => [
                'error'   => 'validationFailed',
                'details' => array_values($errors),
            ],
        ];
    }

    /**
     * The mandatory account verification (`{gateway}/accountinfo`) failed, so no
     * order was sent to OnePay.
     */
    private function accountVerificationFailed(AccountVerificationException $e): array
    {
        return [
            'success' => false,
            'status'  => 403,
            'body'    => [
                'error'     => 'accountVerificationFailed',
                'errorCode' => $e->getErrorCode(),
                'details'   => [$e->getMessage()],
            ],
        ];
    }

    private function missingParameter(string $parameter): array
    {
        return [
            'success' => false,
            'status'  => 400,
            'body'    => [
                'error'   => 'missingParameter',
                'details' => [$parameter . ' is required'],
            ],
        ];
    }

    /**
     * Transport-level failure (DNS, timeout, TLS, reset connection…): OnePay
     * never answered, so it is reported as a gateway error (`502`) instead of
     * letting the exception bubble up as a fatal error / HTML 500 page.
     */
    private function onePayFailed(OnePayException $e): array
    {
        return [
            'success' => false,
            'status'  => 502,
            'body'    => [
                'error'     => 'onePayRequestFailed',
                'errorCode' => 'requestFailed',
                'details'   => [$e->getMessage()],
            ],
        ];
    }
}
