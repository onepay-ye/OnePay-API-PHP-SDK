# OnePay API — All Parameters

Source: <https://one-pay.info/documentation> (One Pay RESTful Web API Reference 1.1.1)

Base URLs:

| Environment | Base URL |
|-------------|----------|
| Production  | `https://one-pay.info/api/v2/` |
| Sandbox     | `https://one-pay.info/api/v2/sandbox/` |

> Payloads are sent exactly as documented here. Responses are camelCase, except
> `payment-methods` and `currencies` which are returned exactly as OnePay sends them.

> [!IMPORTANT]
> **Usage limits & fair use — تنويه مهم**
>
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

## Common headers (all requests)

| Header | Required | Value |
|--------|----------|-------|
| `Authorization` | yes | `Bearer <JWT_TOKEN>` |
| `Content-Type`  | yes | `application/json` |
| `User-Agent`    | yes | `ONEPAY/1.0` |
| `Accept`        | recommended | `application/json` |

---

## 1) GET `/{gateway}/accountinfo`

> **Mandatory step.** The SDK calls this before every order (`createOrder()`,
> `checkOrder()`) and before both invoice endpoints; it is cached per gateway.
> Use it to confirm that OnePay is reachable and to read the payment methods the
> merchant enabled in the control panel (`paymentsMethod`).
>
> ```php
> $account = $client->verifyAccount('cashpay');          // throws on failure
> $status  = $client->isConnected('cashpay');            // bool
> $methods = $client->getAvailablePaymentMethods('cashpay');
> ```
>
> Possible `AccountVerificationException` codes: `gatewayRequired`, `connectionFailed`,
> `httpError`, `invalidResponse`, `apiDisabled`, `accountInactive`,
> `paymentNameRequired`, `paymentMethodNotAvailable`.

Path parameters:

- `gateway` (string, required) — `cashpay`, `jawali`, `paypal`, `shamilmoney`, `floosak`, `jaib`, `binance`

Response (`200`, identifiers masked):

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

---

## 2) POST `/createorder`

> Requires a successful `GET /{gateway}/accountinfo` (the SDK runs it automatically
> using `payment_name`; see endpoint 1). A failed verification raises
> `AccountVerificationException` and the order is **not** sent.

Body parameters:

| Key | Type | Required | Notes |
|-----|------|----------|-------|
| `payment_name` | string | yes | `cashpay`, `jawali`, `floosak`, `shamilmoney`, `paypal` |
| `currency_id`  | string | yes | `YER`, `SAR`, `USD` |
| `payerPhone`   | string/number | yes | digits only, no `+` prefix — e.g. `967700000000` |
| `payerEmail`   | string | yes | valid e-mail |
| `beneficiaryList` | array | yes | at least one item |
| `des`          | string | no | order description |

Each `beneficiaryList` item:

| Key | Type | Required | Notes |
|-----|------|----------|-------|
| `amount`   | number  | yes | unit price |
| `itemName` | string  | yes | item label |
| `quantity` | integer | yes | min `1` |
| `des`      | string  | no  | item description |

Example request:

```json
{
  "payment_name": "cashpay",
  "currency_id": "USD",
  "payerPhone": "967700000000",
  "payerEmail": "user@example.com",
  "beneficiaryList": [
    { "amount": 1000, "itemName": "ساعة", "quantity": 5 },
    { "amount": 100, "itemName": "نظارة", "quantity": 1 }
  ],
  "des": "شراء ساعة"
}
```

Response (`200`):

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
        "amount": { "currency": "USD", "feeAmount": 102, "finalAmount": 4998, "totalOrderAmount": 5100 },
        "resultCode": 1,
        "resultMessage": "Your order request has been created successfully",
        "paymentGateway": "cashpay",
        "orderStatus": "CREATED"
      }
    }
  ]
}
```

---

## 3) POST `/checkorder`

> Also preceded by the account verification when `payment_name` is present.
>
> **`payerEmail` is ignored in this API version.** Check order is identified only
> by `requestId` + `orderId`; any `payerEmail` value is accepted and unused.

Body parameters:

| Key | Type | Required |
|-----|------|----------|
| `payment_name` | string | yes |
| `requestId`    | string | yes |
| `orderId`      | string | yes |

Example request:

```json
{
  "payment_name": "cashpay",
  "requestId": "66ae540d9736d",
  "orderId": "order.pay-379-5825"
}
```

Response (`200`):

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

Order not found (`400`):

```json
{ "error": [ { "orderStatus": { "message": "Order not found or does not belong to this merchant.", "status": -1 } } ] }
```

---

## 4) GET `/{gateway}/invoice/list/{payerEmail}`

| Parameter | In | Type | Required |
|-----------|----|------|----------|
| `gateway` | path | string | yes |
| `payerEmail` | path | string | yes |

Response (`200`) — `count`, `items[]`, `responseStatus`. Invoice item fields:
`orderId`, `merchantName`, `merchantId`, `merchantEmail`, `payerPhone`, `payerEmail`,
`requestIdRes`, `orderDescription`, `currencyName`, `totalAmount`, `resultMessage`,
`orderDate`, `confirmPayment`, `userConfirmAgreement`, `status`.

---

## 5) GET `/{gateway}/invoice/id/{requestIdRes}`

| Parameter | In | Type | Required |
|-----------|----|------|----------|
| `gateway` | path | string | yes |
| `requestIdRes` | path | string | yes — invoice request ID or order ID |

Response (`200`): same invoice item shape inside `success[0].items[]`, plus `count` and `responseStatus`.

---

## 6) POST `/payment-methods`

Payload (unchanged):

```json
{ "token": "<merchant token>" }
```

Response (`200`, unchanged):

```json
{ "status": 1, "message": ["jawali", "cashpay"] }
```

---

## 7) POST `/currencies`

Payload (unchanged):

```json
{ "token": "<merchant token>" }
```

Response (`200`, unchanged) — `rates` holds **one object per available currency**:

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
| `status` | int | `1` success, `0` error (`message` explains the failure) |
| `base_currency` | string | pivot currency the rates are quoted against (`YER`) |
| `rates[]` | array | one entry per currency enabled in the panel |
| `rates[].currency_code` | string | ISO code (`USD`, `SAR`, …) |
| `rates[].currency_name` | string | currency display name |
| `rates[].buy_rate` | float | buy rate against `base_currency` |
| `rates[].sell_rate` | float | sell rate against `base_currency` |
| `rates[].updated_at` | string | last update (`Y-m-d H:i:s`) |

Additional currencies are simply additional items; always resolve a rate by
`currency_code`, not by array index.

Errors for this endpoint: `400` with
`{"status":0,"message":"Missing authentication credentials (token, license, or x-merchant-id)."}`,
`401` with `{"status":0,"message":"Invalid merchant credentials."}`, and `405` for a
non-POST method.

---

## Error responses

| Status | Meaning | Body |
|--------|---------|------|
| `400` | Bad request / invalid action | `{"error":[{"message":"Invalid Action"}]}` |
| `401` | Unauthorized | `{"error":[{"message":"Access Denied"}]}` |
| `403` | Forbidden | `{"error":[{"message":"Access Denied"}]}` |
| `404` | Not found | `{"error":[{"message":"..."}]}` |
| `405` | Method not allowed | `{"error":[{"message":"Method Not Allowed, ..."}]}` |
| `406` | Not acceptable / illegal input | `{"error":[{"message":"Illegal input for operation."}]}` |
| `502` | Bad gateway (unsupported gateway) | `{"error":[{"message":"Bad Gateway"}]}` |

SDK-side errors (no request sent):

```json
{ "error": "validationFailed", "details": ["payment_name is required"] }
```

Account verification failures (`403`, nothing is forwarded to OnePay):

```json
{
  "error": "accountVerificationFailed",
  "errorCode": "paymentMethodNotAvailable",
  "details": ["Payment method \"jawali\" is not enabled for this merchant account. Available: cashpay, floosak."]
}
```

Transport failures (`502`, OnePay unreachable — no fatal error is raised):

```json
{
  "error": "onePayRequestFailed",
  "errorCode": "requestFailed",
  "details": ["HTTP Request failed: cURL error 28: Connection timed out"]
}
```

---

## 8) Webhooks

See the "Webhooks & signature verification" section in the main `README.md`.
