<?php

namespace OnePay\Validation;

class OrderValidator
{
    private const GATEWAYS = [
        'cashpay',
        'jawali',
        'floosak',
        'shamilmoney',
        'onecash',
        'jaib',
        'binance',
        'paypal',
    ];

    private const CURRENCIES = [
        'YER',
        'SAR',
        'USD',
    ];

    /**
     * Payloads use the exact keys documented by the OnePay REST API.
     *
     * @param array      $body   Order payload (`payment_name`, `currency_id`, ...).
     * @param array|null $errors Filled with a list of human readable errors.
     */
    public static function validateCreateOrder(array $body, &$errors = null): bool
    {
        $errors = [];

        $required = [
            'payment_name',
            'currency_id',
            'payerPhone',
            'payerEmail',
            'beneficiaryList',
        ];

        foreach ($required as $field) {
            if (!isset($body[$field]) || $body[$field] === '') {
                $errors[] = $field . ' is required';
            }
        }

        if (isset($body['payment_name']) && !in_array($body['payment_name'], self::GATEWAYS, true)) {
            $errors[] = 'payment_name must be one of: ' . implode(', ', self::GATEWAYS);
        }

        if (isset($body['currency_id']) && !in_array($body['currency_id'], self::CURRENCIES, true)) {
            $errors[] = 'currency_id must be one of: ' . implode(', ', self::CURRENCIES);
        }

        if (isset($body['payerPhone']) && !preg_match('/^[0-9+]{6,15}$/', (string)$body['payerPhone'])) {
            $errors[] = 'payerPhone invalid format';
        }

        if (isset($body['payerEmail']) && !filter_var($body['payerEmail'], FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'payerEmail invalid';
        }

        if (isset($body['beneficiaryList']) && !is_array($body['beneficiaryList'])) {
            $errors[] = 'beneficiaryList must be an array';
        } elseif (isset($body['beneficiaryList'])) {
            if ($body['beneficiaryList'] === []) {
                $errors[] = 'beneficiaryList must contain at least one item';
            }

            foreach ($body['beneficiaryList'] as $index => $item) {
                if (!is_array($item)) {
                    $errors[] = "beneficiaryList[$index] must be an object";
                    continue;
                }

                if (!isset($item['amount']) || !is_numeric($item['amount'])) {
                    $errors[] = "beneficiaryList[$index].amount required numeric";
                }

                if (!isset($item['itemName']) || $item['itemName'] === '') {
                    $errors[] = "beneficiaryList[$index].itemName required";
                }

                if (!isset($item['quantity']) || !is_numeric($item['quantity']) || (int)$item['quantity'] < 1) {
                    $errors[] = "beneficiaryList[$index].quantity required positive integer";
                }
            }
        }

        return $errors === [];
    }

    /**
     * @param array      $body   Check order payload (`payment_name`, `requestId`, `orderId`).
     * @param array|null $errors Filled with a list of human readable errors.
     */
    public static function validateCheckOrder(array $body, &$errors = null): bool
    {
        $errors = [];

        $required = ['payment_name', 'requestId', 'orderId'];

        foreach ($required as $field) {
            if (!isset($body[$field]) || $body[$field] === '') {
                $errors[] = $field . ' is required';
            }
        }

        if (isset($body['payment_name']) && !in_array($body['payment_name'], self::GATEWAYS, true)) {
            $errors[] = 'payment_name must be one of: ' . implode(', ', self::GATEWAYS);
        }

        if (isset($body['orderId']) && !is_string($body['orderId'])) {
            $errors[] = 'orderId must be a string';
        }

        if (isset($body['requestId']) && !is_string($body['requestId'])) {
            $errors[] = 'requestId must be a string';
        }

        // `payerEmail` is ignored in this API version: check order works only with
        // the order identifiers (`requestId` + `orderId`), so it is not validated.
        return $errors === [];
    }
}
