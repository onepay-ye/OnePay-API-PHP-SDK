# API Reference — OnePay Proxy

The proxy in `examples/proxy_router.php` mirrors the OnePay REST API: payloads are
forwarded exactly as documented, responses come back camelCase (except
`payment-methods` and `currencies`, which are returned verbatim).

| Method | Proxy path | OnePay endpoint | SDK method |
|--------|------------|-----------------|------------|
| GET  | `/{gateway}/accountinfo` | `GET /{gateway}/accountinfo` | `getAccountInfo()` / `verifyAccount()` |
| POST | `/createorder` | `POST /createorder` | `createOrder()` |
| POST | `/checkorder` | `POST /checkorder` | `checkOrder()` |
| GET  | `/{gateway}/invoice/list/{payerEmail}` | `GET /{gateway}/invoice/list/{payerEmail}` | `getInvoiceList()` |
| GET  | `/{gateway}/invoice/id/{requestIdRes}` | `GET /{gateway}/invoice/id/{requestIdRes}` | `getInvoiceById()` |
| POST | `/payment-methods` | `POST /payment-methods` | `getPaymentMethods()` |
| POST | `/currencies` | `POST /currencies` | `getCurrencies()` |

> `/{gateway}/accountinfo` is the **mandatory step 0**: it confirms the OnePay
> connection and returns the `paymentsMethod` list enabled in the merchant control
> panel. `createorder`, `checkorder` and the invoice routes call it automatically
> (cached per gateway) before forwarding.

## Conventions

- All request bodies are JSON (`Content-Type: application/json`).
- Payload keys are the ones documented by OnePay: `payment_name`, `currency_id`,
  `payerPhone`, `payerEmail`, `beneficiaryList`, `des`, `requestId`, `orderId`.
- Responses keep OnePay's own shape: camelCase for account/order/invoice endpoints,
  untouched snake_case for `currencies` (`base_currency`, `currency_code`, …).
- Upstream HTTP status codes are preserved (`400`, `401`, `403`, `404`, `405`, `406`, `502`).
- SDK validation failures return `422` with `{ "error": "validationFailed", "details": [...] }`.
- Missing proxy parameters return `400` with `{ "error": "missingParameter", "details": [...] }`.
- Account verification failures return `403` with
  `{ "error": "accountVerificationFailed", "errorCode": "…", "details": [...] }`.
- Transport failures (OnePay unreachable / timeout) return `502` with
  `{ "error": "onePayRequestFailed", "errorCode": "requestFailed", "details": [...] }`.
- Requests are rate-limited according to the merchant plan; abusive or illegal
  usage blocks the account, its orders and service access automatically.

## Examples

### Account info

```bash
curl -X GET "https://your-proxy.example.com/cashpay/accountinfo" \
  -H "Authorization: Bearer <JWT>"
```

### Create order

```bash
curl -X POST "https://your-proxy.example.com/createorder" \
  -H "Content-Type: application/json" \
  -d '{
        "payment_name": "cashpay",
        "currency_id": "USD",
        "payerPhone": "967700000000",
        "payerEmail": "buyer@example.com",
        "beneficiaryList": [{"amount": 1000, "itemName": "Watch", "quantity": 2}]
      }'
```

### Check order

```bash
curl -X POST "https://your-proxy.example.com/checkorder" \
  -H "Content-Type: application/json" \
  -d '{"payment_name":"cashpay","requestId":"66ae540d9736d","orderId":"order.pay-379-5825"}'
```

### Payment methods / currencies

```bash
curl -X POST "https://your-proxy.example.com/payment-methods" \
  -H "Content-Type: application/json" \
  -d '{"token":"65f0000000000"}'

curl -X POST "https://your-proxy.example.com/currencies" \
  -H "Content-Type: application/json" \
  -d '{"token":"65f0000000000"}'
```

See `docs/ALL_PARAMETERS.md` for the full parameter and response reference.
