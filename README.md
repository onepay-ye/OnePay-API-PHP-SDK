# OnePay API SDK (PHP)

Official PHP SDK for the **OnePay** payment gateway
RESTful API reference **1.1.1** — <https://one-pay.info/documentation>

<p align="center">
  <img src="https://one-pay.info/assets/images/onepay.svg" width="180" alt="OnePay" />
</p>

---

## Usage limits & fair use

> [!IMPORTANT]
> **EN** — Requests are **rate-limited according to the plan selected** in the merchant
> control panel. Exceeding your plan limits, or performing any illegal or abusive
> operation (fake orders, card testing, attempts to bypass the limits or to tamper
> with the API), leads to **automatic blocking of the account, all orders and access
> to the service**, without prior notice.
>
> **AR** — الطلبات محدودة حسب **الخطة المختارة** من لوحة تحكم التاجر. تجاوز حدود الخطة، أو
> القيام بأي عملية غير قانونية أو مخالفة (طلبات وهمية، تجربة بطاقات، محاولة تجاوز الحدود
> أو التلاعب بالـ API)، يؤدي إلى **حظر الحساب وجميع الطلبات وإيقاف استخدام الخدمة
> تلقائيًا** دون إشعار مسبق.

---

## Table of contents

- [Usage limits & fair use](#usage-limits--fair-use)
- [What's new](#whats-new)
- [Features](#features)
- [Requirements](#requirements)
- [Installation](#installation)
- [Configuration](#configuration)
- [Account verification (mandatory)](#account-verification-mandatory)
- [Quick start](#quick-start)
- [Payload & response format](#payload--response-format)
- [Response envelope](#response-envelope)
- [Methods](#methods)
  - [Account info](#account-info)
  - [Create order](#create-order)
  - [Check order](#check-order)
  - [Invoice list](#invoice-list)
  - [Invoice by ID](#invoice-by-id)
  - [Payment methods](#payment-methods)
  - [Currencies & exchange rates](#currencies--exchange-rates)
- [Validation](#validation)
- [Error handling](#error-handling)
- [Sandbox mode](#sandbox-mode)
- [Webhooks & signature verification](#webhooks--signature-verification)
- [REST proxy example](#rest-proxy-example)
- [Postman collection](#postman-collection)
- [Project structure](#project-structure)
- [Security](#security)
- [License](#license)

---

## What's new

**1.1.1**

- **Responses are camelCase** — `accountInfo.userUniqId`, `paymentStatus.orderId`,
  `orderStatus.status`, `invoice.items[].requestIdRes`, …
- **Payloads are untouched** — every request body is sent exactly as the OnePay
  REST API documents it (`payment_name`, `currency_id`, `payerPhone`, …).
- `payment-methods` and `currencies` are **pass-through**: the payload sent and the
  response returned are exactly the API contract, with no key rewriting
  (`base_currency`, `currency_code`, `buy_rate`, … stay as-is).
- New methods: `getInvoiceById()`, `getPaymentMethods()`, `getCurrencies()`.
- **Mandatory account verification** — `GET /{gateway}/accountinfo` now runs before
  every order (cached per gateway) so credentials, API status and the payment
  methods enabled in the control panel are checked first.
- Webhook signature verification documented (see [Webhooks](#webhooks--signature-verification)).

---

## Features

- Built on **Guzzle HTTP Client**
- camelCase **responses**, unmodified **payloads**
- **Account verification first** — connectivity + available payment methods
- Internal payload **validation** before any request is sent
- **Sandbox** and **Live** environments
- Ready-to-run **REST proxy** (`examples/proxy_router.php`)
- Complete **Postman collection**
- PSR-4 autoloading, PHP 7.4+

---

## Requirements

| Requirement | Version |
|-------------|---------|
| PHP | `>= 7.4` |
| Composer | any recent |
| cURL extension | enabled |
| OnePay account | verified e-mail + phone, JWT token created in the control panel |

---

## Installation

```bash
composer require onepay-ye/onepay-api-php-sdk
```

For the bundled proxy example you also need Dotenv:

```bash
composer require vlucas/phpdotenv
```

---

## Configuration

Create a `.env` file in the project root (never commit it):

```dotenv
ONEPAY_TOKEN=your_jwt_token_here
ONEPAY_SANDBOX=1
```

`ONEPAY_SANDBOX=1` uses `https://one-pay.info/api/v2/sandbox/`,
`ONEPAY_SANDBOX=0` uses `https://one-pay.info/api/v2/`.

Or pass the token directly:

```php
use OnePay\OnePayClient;

$client = new OnePayClient('YOUR_JWT_TOKEN', true); // true = sandbox
```

Constructor signature:

```php
new OnePayClient(
    string $token,                         // JWT Bearer token
    bool $sandbox = false,                 // sandbox environment
    array $guzzleOptions = [],             // extra Guzzle options (timeouts, proxy, …)
    bool $camelCaseResponses = true,       // camelCase response keys
    bool $requireAccountVerification = true // mandatory accountinfo before orders
);
```

---

## Account verification (mandatory)

> **This step is required before creating an order.** It proves that the merchant
> credentials work, that the OnePay API is enabled for the account, and it returns
> the payment methods enabled in the merchant control panel.

`GET /{gateway}/accountinfo`

```php
use OnePay\OnePayClient;
use OnePay\Exceptions\AccountVerificationException;

$client = new OnePayClient('YOUR_JWT_TOKEN', true);

// Throws AccountVerificationException when OnePay is unreachable or the account is off.
$account = $client->verifyAccount('cashpay');

echo $account['userUniqId'];      // merchant unique id
echo $account['currencyId'];      // account currency
echo $account['environment'];     // live | sandbox

print_r($account['paymentsMethod']); // payment methods enabled in the panel
```

The SDK also calls it **automatically** before `createOrder()`, `checkOrder()` and
both invoice endpoints (once per gateway, then it is cached):

```php
// Same result, without throwing:
if (!$client->isConnected('cashpay')) {
    exit('OnePay is not reachable or the credentials are invalid.');
}

$methods = $client->getAvailablePaymentMethods('cashpay');
// ["jawali", "cashpay", "floosak", "shamilmoney", "paypal"]

if (!$client->supportsPaymentMethod('cashpay', 'jawali')) {
    // the merchant did not enable jawali in the control panel
}

$client->resetAccountVerification();        // re-check on the next call
$client->requireAccountVerification(false); // opt out (not recommended)
```

Expected response (identifiers masked):

```json
{
  "success": [
    {
      "message": "Your Account Info",
      "accountInfo": {
        "userUniqId": "6637a1b2c3d4e",
        "userName": "user****",
        "userEmail": "user****@gmail.com",
        "phoneNumber": "967*******",
        "externalToken": "***************************",
        "apiStatus": true,
        "userAgreement": "enable",
        "userAgreementUrl": "https://one-pay.info/api/v2/agreement.php",
        "currencyId": "USD",
        "environment": "sandbox",
        "paymentsMethod": [
          "jawali",
          "cashpay",
          "floosak",
          "shamilmoney",
          "paypal"
        ],
        "beneficiaryList": [
          "77xxxxxxx1",
          "77xxxxxxx2"
        ]
      },
      "status": true
    }
  ]
}
```

Verification fails — and **no order is sent** — when:

| `errorCode` | Meaning |
|-------------|---------|
| `gatewayRequired` | no gateway was provided |
| `connectionFailed` | OnePay is unreachable (DNS, timeout, TLS, network) |
| `httpError` | OnePay returned a non-2xx status (bad token, wrong environment) |
| `invalidResponse` | unexpected `accountinfo` payload |
| `apiDisabled` | `apiStatus` is `false` — enable the API in the control panel |
| `accountInactive` | `status` is `false` for this gateway |
| `paymentNameRequired` | `createOrder()` payload has no `payment_name` |
| `paymentMethodNotAvailable` | the gateway is not enabled for the merchant account |

```php
try {
    $client->createOrder($payload);
} catch (AccountVerificationException $e) {
    echo $e->getErrorCode();  // e.g. paymentMethodNotAvailable
    echo $e->getMessage();
}
```

> Verification only checks readiness — it never blocks a legitimate payment that
> OnePay itself accepts. Disable it only if you already verify the account on your
> own servers.
>
> Each verified gateway costs **one extra `accountinfo` request per client
> instance**; the result is cached, so subsequent orders in the same process reuse
> it. Keep that in mind for your plan's request limits.

---

## Quick start

```php
<?php

require __DIR__ . '/vendor/autoload.php';

use OnePay\OnePayClient;
use OnePay\Exceptions\AccountVerificationException;
use OnePay\Exceptions\OnePayException;

$client = new OnePayClient('YOUR_JWT_TOKEN', true);

try {
    // Step 0 (mandatory): verify the connection and read the enabled payment methods.
    $account = $client->verifyAccount('cashpay');

    if (!in_array('cashpay', $account['paymentsMethod'] ?? [], true)) {
        exit('cashpay is not enabled for this merchant account.');
    }

    // Step 1: create the order — the SDK verifies the account again if needed.
    $result = $client->createOrder([
        'payment_name'    => 'cashpay',
        'currency_id'     => 'USD',
        'payerPhone'      => '967700000000',
        'payerEmail'      => 'buyer@example.com',
        'beneficiaryList' => [
            ['amount' => 1000, 'itemName' => 'Watch', 'quantity' => 5],
        ],
        'des' => 'Order for a watch',
    ]);

    if ($result['success']) {
        $payment = $result['data']['success'][0]['paymentStatus'] ?? [];

        echo $payment['orderId']      ?? '';  // order.pay-379-5825
        echo $payment['requestIdRes'] ?? '';  // 66ae540d9736d
        echo $payment['confirmUrl']   ?? '';  // payment page
    } else {
        // HTTP-level failure (4xx / 5xx)
        print_r($result);
    }
} catch (AccountVerificationException $e) {
    echo 'Account verification failed: ' . $e->getErrorCode() . ' — ' . $e->getMessage();
} catch (OnePayException $e) {
    echo 'SDK error: ' . $e->getMessage();
}
```

---

## Payload & response format

**Payloads are never rewritten by the SDK.** Send the body exactly as it appears in
the OnePay documentation:

```json
{
  "payment_name": "cashpay",
  "currency_id": "USD",
  "payerPhone": "967700000000",
  "payerEmail": "user@example.com",
  "beneficiaryList": [
    { "amount": 1000, "itemName": "ساعة", "quantity": 5 }
  ],
  "des": "شراء ساعة"
}
```

| Endpoint | Payload keys |
|----------|--------------|
| `accountinfo` | — (GET, verified automatically before orders) |
| `createorder` | `payment_name`, `currency_id`, `payerPhone`, `payerEmail`, `beneficiaryList[]`, `des` |
| `checkorder` | `payment_name`, `requestId`, `orderId` |
| `payment-methods` | `token` |
| `currencies` | `token` |

**Responses are camelCase** for account, order and invoice endpoints
(`success[0].paymentStatus.orderId`, `orderStatus.status`, `items[].requestIdRes`, …).

**Exceptions — no rewriting at all:**

- `POST /payment-methods` → `{ "status": 1, "message": ["jawali", "cashpay"] }`
- `POST /currencies` → `{ "status": 1, "base_currency": "YER", "rates": [{ "currency_code": "USD", … }, { "currency_code": "SAR", … }] }`

Both the payload (`token`) and the response (snake_case included) are returned exactly
as OnePay sends them.

---

## Response envelope

Every SDK call returns the same envelope:

```php
[
    'success' => true,      // HTTP status is 2xx
    'status'  => 200,       // HTTP status code
    'data'    => [...],     // decoded JSON body (camelCase for account/order/invoice)
    'headers' => [...],     // response headers
]
```

> `success` only reflects the HTTP layer. Always check the OnePay business result inside
> `data` — e.g. `success[0].paymentStatus.resultCode`, `success[0].orderStatus.status`,
> or an `error` key.

If you ever need the raw, untouched keys:

```php
$client->useCamelCaseResponses(false);
```

---

## Methods

### Account info

The mandatory first call. Use `verifyAccount()` to validate the connection and get
the enabled payment methods, or `getAccountInfo()` for the raw OnePay response.

```php
$account = $client->verifyAccount('cashpay');   // camelCase accountInfo block, throws on failure
$result  = $client->getAccountInfo('cashpay');  // full API response envelope
```

`GET /{gateway}/accountinfo`

```json
{
  "success": [
    {
      "message": "Your Account Info",
      "accountInfo": {
        "userUniqId": "6637a1b2c3d4e",
        "userName": "user****",
        "userEmail": "user****@gmail.com",
        "phoneNumber": "967*******",
        "externalToken": "***************************",
        "apiStatus": true,
        "userAgreement": "enable",
        "userAgreementUrl": "https://one-pay.info/api/v2/agreement.php",
        "currencyId": "USD",
        "environment": "sandbox",
        "paymentsMethod": [
          "jawali",
          "cashpay",
          "floosak",
          "shamilmoney",
          "paypal"
        ],
        "beneficiaryList": [
          "77xxxxxxx1",
          "77xxxxxxx2"
        ]
      },
      "status": true
    }
  ]
}
```

| Field | Meaning |
|-------|---------|
| `apiStatus` | API access enabled for the account |
| `userAgreement` | merchant agreement status (`enable` / `disable`) |
| `currencyId` | default account currency |
| `environment` | `live` or `sandbox` |
| `paymentsMethod` | payment methods enabled in the control panel |
| `beneficiaryList` | masked beneficiary wallets |

---

### Create order

> The SDK verifies `GET /{payment_name}/accountinfo` first (step 0) and throws
> `AccountVerificationException` if the account cannot be verified or the gateway
> is not enabled in the control panel.

```php
$result = $client->createOrder([
    'payment_name'    => 'cashpay',
    'currency_id'     => 'USD',
    'payerPhone'      => '967700000000',
    'payerEmail'      => 'user@example.com',
    'beneficiaryList' => [
        ['amount' => 1000, 'itemName' => 'ساعة', 'quantity' => 5],
        ['amount' => 100,  'itemName' => 'نظارة',   'quantity' => 1],
    ],
    'des' => 'شراء ساعة',
]);
```

`POST /createorder`

```json
{
  "success": [
    {
      "message": "SUCCESS",
      "paymentStatus": {
        "orderId": "order.pay-379-5825",
        "requestIdRes": "66ae540d9736d",
        "confirmUrl": "https://gateway.example.com/confirm/...",
        "merchantId": "65f0000000000",
        "payerPhone": "967700000000",
        "payerEmail": "user@example.com",
        "orderDescription": [
          {
            "itemName": "ساعة",
            "quantity": 5,
            "unitPrice": 1000,
            "totalPrice": 5000,
            "totalAmountFee": 100,
            "totalAmount": 4900
          }
        ],
        "amount": {
          "currency": "USD",
          "feeAmount": 102,
          "finalAmount": 4998,
          "totalOrderAmount": 5100
        },
        "resultCode": 1,
        "resultMessage": "Your order request has been created successfully",
        "paymentGateway": "cashpay",
        "orderStatus": "CREATED"
      }
    }
  ]
}
```

`confirmUrl` is the page you redirect the payer to.

---

### Check order

> `payerEmail` is **ignored** in this API version: the order is identified by
> `requestId` + `orderId` only, and the SDK does not validate or send an e-mail here.

```php
$result = $client->checkOrder([
    'payment_name' => 'cashpay',
    'requestId'    => '66ae540d9736d',
    'orderId'      => 'order.pay-379-5825',
]);
```

`POST /checkorder`

```json
{
  "success": [
    {
      "orderStatus": {
        "orderId": "order.pay-379-5825",
        "items": [
          { "itemName": "ساعة", "quantity": 1, "totalAmount": 198, "totalPrice": 198 }
        ],
        "requestId": "66ae540d9736d",
        "currency": "YER",
        "payerMsisdn": "967700000000",
        "payerEmail": "user@example.com",
        "orderDate": "2026-11-26 20:27:33",
        "orderAmount": 198,
        "feeAmount": 0,
        "finalTotalAmount": 198,
        "message": "Order has already been paid successfully.",
        "code": 1,
        "status": "ACCEPTED"
      }
    }
  ]
}
```

`status` values include `CREATED`, `PENDING`, `ACCEPTED`, `REJECTED`, `CANCELLED`,
`EXPIRED`, `REFUNDED`, `PARTIALLY_REFUNDED`.

---

### Invoice list

```php
$result = $client->getInvoiceList('cashpay', 'user@example.com');
```

`GET /{gateway}/invoice/list/{payerEmail}`

```json
{
  "success": [
    {
      "count": 183,
      "items": [
        {
          "orderId": "jawali-84-329-463-2616",
          "merchantName": "Academy Store",
          "merchantId": "6a95c53d2eafb",
          "merchantEmail": "merchant@example.com",
          "payerPhone": "967770000000",
          "payerEmail": "user@example.com",
          "requestIdRes": "71-387-640-4741",
          "orderDescription": "Order No: jawali-84-329-463-2616 ...",
          "currencyName": "YER",
          "totalAmount": 1000,
          "resultMessage": "Payment status is unknown ...",
          "orderDate": null,
          "confirmPayment": "0",
          "userConfirmAgreement": "0",
          "status": "UNKNOWN"
        }
      ],
      "responseStatus": 1
    }
  ]
}
```

---

### Invoice by ID

```php
$result = $client->getInvoiceById('cashpay', '66ae540d9736d');
```

`GET /{gateway}/invoice/id/{requestIdRes}` — accepts a request ID **or** an order ID.

```json
{
  "success": [
    {
      "count": 1,
      "responseStatus": 1,
      "items": [
        {
          "orderId": "order.pay-450-69316",
          "merchantName": "Sample Merchant",
          "merchantId": "65f0000000000",
          "payerPhone": "967770000000",
          "payerEmail": "user@example.com",
          "requestIdRes": "66ae540d9736d",
          "currencyName": "YER",
          "totalAmount": "5660.00",
          "confirmPayment": 0,
          "userConfirmAgreement": 0,
          "status": "CREATED"
        }
      ]
    }
  ]
}
```

---

### Payment methods

```php
$result = $client->getPaymentMethods('65f0000000000'); // merchant token
```

`POST /payment-methods` — payload `{"token": "65f0000000000"}`, response returned verbatim:

```json
{ "status": 1, "message": ["jawali", "cashpay"] }
```

---

### Currencies & exchange rates

```php
$result = $client->getCurrencies('65f0000000000'); // merchant token
```

`POST /currencies` — payload `{"token": "65f0000000000"}`, response returned verbatim.
`rates` is an **array with one object per available currency**, all priced against
`base_currency` (currently `YER`):

```json
{
  "status": 1,
  "base_currency": "YER",
  "rates": [
    {
      "currency_code": "USD",
      "currency_name": "US Dollar",
      "buy_rate": 533,
      "sell_rate": 535,
      "updated_at": "2026-09-10 23:28:36"
    },
    {
      "currency_code": "SAR",
      "currency_name": "Saudi Riyal",
      "buy_rate": 140,
      "sell_rate": 140.5,
      "updated_at": "2026-09-10 23:28:36"
    }
  ]
}
```

| Field | Type | Meaning |
|-------|------|---------|
| `status` | int | `1` = success, `0` = error (see `message`) |
| `base_currency` | string | pivot currency the rates are quoted against (`YER`) |
| `rates[]` | array | one object **per currency** — never assume a single element |
| `rates[].currency_code` | string | ISO code (`USD`, `SAR`, `YER`, …) |
| `rates[].currency_name` | string | currency display name |
| `rates[].buy_rate` | float | rate used when buying this currency from OnePay |
| `rates[].sell_rate` | float | rate used when collecting/selling this currency |
| `rates[].updated_at` | string | last update time (`Y-m-d H:i:s`) |

Each additional currency enabled in the panel appears as another item in `rates`
with the same fields, so look the rate up by `currency_code` instead of by index:

```php
$rates = [];
foreach ($result['data']['rates'] as $rate) {
    $rates[$rate['currency_code']] = $rate;
}

$usd = $rates['USD'] ?? null;

echo $usd['buy_rate'];  // 533
echo $usd['sell_rate']; // 535
```

> These two endpoints keep their snake_case response keys on purpose.

---

## Validation

Validate a payload locally before sending it:

```php
use OnePay\Validation\OrderValidator;

$payload = [
    'payment_name'    => 'cashpay',
    'currency_id'     => 'USD',
    'payerPhone'      => '967700000000',
    'payerEmail'      => 'buyer@example.com',
    'beneficiaryList' => [['amount' => 100, 'itemName' => 'Watch', 'quantity' => 2]],
];

if (!OrderValidator::validateCreateOrder($payload, $errors)) {
    print_r($errors);
    // ["payment_name must be one of: cashpay, jawali, ..."]
}

if (!OrderValidator::validateCheckOrder($checkPayload, $checkErrors)) {
    print_r($checkErrors);
}
```

Rules:

- `payment_name` — one of `cashpay`, `jawali`, `floosak`, `shamilmoney`, `onecash`, `jaib`, `binance`, `paypal`
- `currency_id` — one of `YER`, `SAR`, `USD`
- `payerPhone` — `6` to `15` digits, optional leading `+`
- `payerEmail` — valid e-mail (**create order only**; ignored by `checkorder`)
- `beneficiaryList` — non-empty array; each item needs `amount` (numeric),
  `itemName` (non-empty) and `quantity` (integer ≥ 1)
- Check order requires `payment_name`, `requestId`, `orderId` — the payer e-mail is
  no longer part of this call and is not validated

---

## Error handling

**1. SDK / validation errors**

```php
try {
    $client->createOrder($payload);
} catch (AccountVerificationException $e) {
    // accountinfo failed — nothing was sent to OnePay
    echo $e->getErrorCode();
} catch (OnePayException $e) {
    // empty token, network failure, Guzzle exception
}
```

With `ApiHandler` (used by the proxy) validation issues never reach the network:

```json
{ "error": "validationFailed", "details": ["payment_name is required"] }
```

Account verification failures return `403` with the reason:

```json
{
  "error": "accountVerificationFailed",
  "errorCode": "apiDisabled",
  "details": ["The OnePay API is disabled for this merchant account. Enable it in the control panel."]
}
```

Transport failures (OnePay unreachable) never escape as a fatal error; they return `502`:

```json
{
  "error": "onePayRequestFailed",
  "errorCode": "requestFailed",
  "details": ["HTTP Request failed: cURL error 28: Connection timed out"]
}
```

**2. OnePay API errors** — returned in `data` with their HTTP status:

```json
{ "error": [ { "message": "Access Denied" } ] }
```

| Status | Meaning |
|--------|---------|
| `400` | Invalid action / bad request |
| `401` | Unauthorized |
| `403` | Forbidden |
| `404` | Invoice or resource not found |
| `405` | Method not allowed |
| `406` | Illegal input for operation |
| `502` | Bad gateway (unsupported gateway) |

---

## Sandbox mode

```php
$sandbox = new OnePayClient($token, true);   // https://one-pay.info/api/v2/sandbox/
$live    = new OnePayClient($token, false);  // https://one-pay.info/api/v2/
```

Use the sandbox while integrating, then switch the flag for production.
Sandbox and live data are completely separate.

---

## Webhooks & signature verification

Secure way to confirm that events received from OnePay are authentic and untampered.

### Main HTTP headers

| Header | Example |
|--------|---------|
| `User-Agent` | `OnePay-Webhook/1.0` |
| `X-OnePay-Timestamp` | `1763001234` |
| `X-OnePay-Event-Type` | `payment.paid` |
| `X-OnePay-Event-Id` | `1b9d6bcd-bbfd-4b2d-9b5d-ab8dfbbd4bed` |
| `X-OnePay-Signature` | `t=1763001234,v1=<hex hmac>` |
| `Content-Type` | `application/json; charset=utf-8` |

The signing secret is generated automatically when you add a webhook endpoint from
the dashboard. Store it securely and never share it.

### How verification works

1. Read the `X-OnePay-Signature` header: `t=<timestamp>,v1=<signature>`.
2. Build the signed string: `timestamp . "." . rawRequestBody`.
3. Compute `HMAC-SHA256` of that string using your signing secret.
4. Compare it with `v1` using a constant-time function (`hash_equals()`).
5. Reject the request if the timestamp is older than **300 seconds** (5 minutes).

> Always use the **raw** request body (`php://input`) — never a re-encoded array.

### Event types

`payment.paid`, `payment.pending`, `payment.failed`, `payment.reversed`,
`payment.expired`, `payment.cancelled`, `payment.refunded`,
`payment.partially_refunded`, and `webhook.test` for dashboard tests.

### Payload

```json
{
  "id": "1b9d6bcd-bbfd-4b2d-9b5d-ab8dfbbd4bed",
  "type": "payment.paid",
  "created_at": "2026-11-26T20:27:33+00:00",
  "env": "live",
  "data": {
    "invoice_id": "order.pay-379-5825",
    "payment_id": "66ae540d9736d",
    "status": "ACCEPTED",
    "amount": 198,
    "fee_amount": 0,
    "total": 198,
    "currency": "YER",
    "payment_method": "cashpay",
    "payer_email": "user@example.com",
    "product_name": "ساعة",
    "quantity": 1,
    "purchased_for": null,
    "paid_at": "2026-11-26 20:27:33"
  }
}
```

### PHP example

```php
<?php
declare(strict_types=1);

$secret  = 'YOUR_SIGNING_SECRET'; // من لوحة التحكم
$rawBody = file_get_contents('php://input');
$header  = $_SERVER['HTTP_X_ONEPAY_SIGNATURE'] ?? '';

// t=...,v1=...
$parts = [];
foreach (explode(',', $header) as $part) {
    [$key, $value] = explode('=', trim($part), 2);
    $parts[trim($key)] = trim($value);
}

$timestamp = (int)($parts['t'] ?? 0);
$v1        = strtolower($parts['v1'] ?? '');

// 5 minutes freshness window
if (abs(time() - $timestamp) > 300) {
    http_response_code(401);
    exit('Timestamp expired');
}

$signed   = $timestamp . '.' . $rawBody;
$expected = hash_hmac('sha256', $signed, $secret);

if (!hash_equals($expected, $v1)) {
    http_response_code(401);
    exit('Invalid signature');
}

// Signature is valid — safe to process
$event = json_decode($rawBody, true);

if (($event['type'] ?? '') === 'payment.paid') {
    // fulfill the order using $event['data']['invoice_id']
}

http_response_code(200);
echo json_encode(['received' => true]);
```

### Checklist

- Verify **before** parsing or trusting the body.
- Respond with `2xx` quickly, then process asynchronously if needed.
- Make handling **idempotent** using `X-OnePay-Event-Id` / `data.invoice_id`.
- Never log the signing secret.

---

## REST proxy example

`examples/proxy_router.php` exposes the SDK as a small REST service:

| Method | Path |
|--------|------|
| GET  | `/{gateway}/accountinfo` |
| POST | `/createorder` |
| POST | `/checkorder` |
| GET  | `/{gateway}/invoice/list/{payerEmail}` |
| GET  | `/{gateway}/invoice/id/{requestIdRes}` |
| POST | `/payment-methods` |
| POST | `/currencies` |

`createorder`, `checkorder` and the invoice routes verify `/{gateway}/accountinfo`
first; when verification fails the proxy answers `403` with
`{ "error": "accountVerificationFailed", "errorCode": "…" }` and forwards nothing.

Run it with PHP's built-in server:

```bash
php -S localhost:8080 -t examples
```

Then call it with the same payload the OnePay API expects:

```bash
curl -X POST http://localhost:8080/createorder \
  -H "Content-Type: application/json" \
  -d '{
        "payment_name": "cashpay",
        "currency_id": "USD",
        "payerPhone": "967700000000",
        "payerEmail": "buyer@example.com",
        "beneficiaryList": [{"amount":1000,"itemName":"Watch","quantity":2}]
      }'
```

---

## Postman collection

```
postman/OnePay-FULL.postman_collection.json
```

Contains all endpoints. Set the collection variables `base_url`, `token`, `gateway`,
`payerEmail`, `merchantId` and `requestIdRes`.

---

## Project structure

```
onepay-php-sdk/
├── src/
│   ├── OnePayClient.php          # HTTP client + endpoints + account verification
│   ├── Handlers/
│   │   └── ApiHandler.php        # validation + error envelopes
│   ├── Support/
│   │   └── CaseConverter.php     # camelCase response keys
│   ├── Validation/
│   │   └── OrderValidator.php
│   └── Exceptions/
│       ├── OnePayException.php
│       └── AccountVerificationException.php
├── examples/
│   └── proxy_router.php
├── docs/
│   ├── ALL_PARAMETERS.md
│   └── API_REFERENCE.md
├── postman/
│   └── OnePay-FULL.postman_collection.json
├── composer.json
└── README.md
```

---

## Security

- Never commit `.env` or your JWT token.
- Always use HTTPS.
- Rotate API keys periodically.
- Do not expose the token in browser-side JavaScript.
- Verify webhook signatures on your server before trusting a payment status.

---

## License

MIT

## Developer

**Essam Dev** — <https://essam-art.com>

GitHub: <https://github.com/onepay-ye>
