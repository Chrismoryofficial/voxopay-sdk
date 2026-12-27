# Public API reference

Base: `https://voxopay.com/v1`. Every request needs
`Authorization: Bearer sk_test_…` (or `sk_live_…`). Request and response
bodies are JSON; field names are camelCase.

Send amounts as strings written normally: `"12.50"` USD, `"250000"` TZS.
A JSON integer without quotes is read in the currency's smallest unit
(`1250` USD is 12.50). Floats are refused. Every amount in a response is an
integer in the smallest unit, next to `amountFormatted` for display.

Each scope comes from the key. A key without the scope gets `403`
`scope_missing`, with `details.required` naming the scope.

## Reference data

| Method | Path | Notes |
| --- | --- | --- |
| GET | `/ping` | `ok`, `mode`, `merchant` (`id`, `businessName`, `country`, `verified`, `liveEnabled`), `key` (`id`, `name`, `scopes`), `apiVersion`, `serverTime` |
| GET | `/methods` | Query `country` (defaults to the business's). Returns `country`, `mode`, `currencies[]` (`currency`, `decimals`, `methods[]` of `{code, label}`), `mobileNetworks` |
| GET | `/gateways` | `mode`, `gateways[]` (`id`, `name`, `countries`, `currencies`, `methods`) |
| GET | `/rates` | `base` (`USD`), `rates` (units per 1 USD), `updatedAt` |
| POST | `/convert` | Body `amount`, `from`, `to`. Returns `from`, `to` (each `currency`, `amount`, `formatted`) and `rate` |
| GET | `/events` | `events[]`, `signatureHeader`, `verification`, `timestampTolerance` |

## Charges

| Method | Path | Scope |
| --- | --- | --- |
| POST | `/charges` | `charges:write` |
| GET | `/charges` | `charges:read` |
| GET | `/charges/{id}` | `charges:read` |
| POST | `/charges/{id}/sync` | `charges:read` |
| POST | `/charges/{id}/refunds` | `refunds:write` |
| GET | `/charges/{id}/refunds` | `refunds:read` |

`{id}` may be the charge id or your own `reference`.

### POST /charges

| Field | Type | Notes |
| --- | --- | --- |
| `amount` | integer | Required. |
| `currency` | string | Required. ISO 4217. |
| `method` | string | Required. `CARD`, `MOBILE_MONEY`, `BANK_TRANSFER`, `STABLECOIN`. |
| `customer` | object | `phone`, `name`, `email`. `phone` is required for `MOBILE_MONEY` (`422 phone_required`), in international form. |
| `country` | string | ISO 3166-1 alpha-2. For mobile money an international phone decides; a contradiction is `422 country_mismatch`. |
| `network` | string | Mobile-money network, e.g. `MPESA`. Up to 32 characters. |
| `reference` | string | Yours, unique per business. Letters, digits, `-` and `_`, up to 60. Generated if omitted. |
| `description` | string | Up to 300 characters. |
| `metadata` | object | Returned on the charge and on every webhook about it. |
| `returnUrl` | string | Where a redirect flow sends the payer back. |
| `callbackUrl` | string | Webhook URL for this charge's events. |
| `subaccountCode` | string | Splits the payment with a subaccount. |
| `gateway` | string | Optional. One id from `GET /gateways`; only that gateway is tried, with no failover. `422 gateway_unknown` / `gateway_unavailable` when it cannot be used. |

Returns `201` with `{ "charge": Charge }`.

### Charge

`id`, `object` (`"charge"`), `reference`, `mode`, `amount`,
`amountFormatted`, `currency`, `method`, `status`, `source`, `country`,
`description`, `metadata`, `fee`, `net`, `amountRefunded`, `refundable`,
`paymentDetails`, `nextAction`, `failureCode`, `failureMessage`, `paidAt`,
`createdAt`, `updatedAt`, and `customerId` when a customer is attached.

`status`: `PENDING`, `SUCCEEDED`, `FAILED`, `CANCELLED`, `REFUNDED`,
`PARTIALLY_REFUNDED`.

`nextAction.type`: `ussd`, `redirect` (with `url`) or
`display_instructions`.

### GET /charges

Query: `status`, `method`, `currency`, `customerId`, `from`, `to`
(`YYYY-MM-DD`), `page`, `perPage` (1–100, default 25). Returns
`{ "data": Charge[], "meta": { "total", "page", "perPage", "pages" } }`.

### Refunds

`POST /charges/{id}/refunds` with optional `amount` (full refund when
omitted) and `reason` (up to 300). Returns `201` with `{ refund, charge }`.
`GET /charges/{id}/refunds` returns `{ refunds: Refund[] }`.

Refund: `id`, `object` (`"refund"`), `transactionId`, `amount`,
`amountFormatted`, `currency`, `reason`, `status`, `failureMessage`,
`createdAt`.

## Payouts (transfers)

| Method | Path | Scope |
| --- | --- | --- |
| POST | `/transfers` | `transfers:write` |
| GET | `/transfers` | `transfers:read` |
| GET | `/transfers/{id}` | `transfers:read` |
| POST | `/transfers/quote` | `transfers:read` |

### POST /transfers

| Field | Type | Notes |
| --- | --- | --- |
| `amount` | integer | Required. |
| `currency` | string | Required. Must match a wallet you hold. |
| `method` | string | Required. `MOBILE_MONEY`, `BANK_TRANSFER`, `STABLECOIN`. |
| `destination` | object | Required. `MOBILE_MONEY`: `phone`, `network`. `BANK_TRANSFER`: `accountNumber`, `bankCode`, `accountName`. `STABLECOIN`: `address`, `network`. |
| `narration` | string | Up to 160 characters. |
| `reference` | string | Yours, unique per business. |
| `callbackUrl` | string | Webhook URL for this transfer's events. |

The amount and the fee leave the balance when the transfer is created; a
failed transfer credits both back. Returns `201` with `{ transfer }`.

Transfer: `id`, `object` (`"transfer"`), `mode`, `reference`, `kind`,
`amount`, `amountFormatted`, `fee`, `total`, `currency`, `method`, `status`,
`destination`, `destinationLabel`, `narration`, `failureCode`,
`failureMessage`, `completedAt`, `createdAt`, `updatedAt`, and `fx` when a
conversion was involved.

`status`: `PENDING`, `AWAITING_APPROVAL`, `PROCESSING`, `SUCCEEDED`,
`FAILED`, `REVERSED`.

`POST /transfers/quote` takes `amount`, `currency`, `method` and returns
`amount`, `fee`, `total`, `currency`, `available`, `sufficient`. Nothing is
created.

`GET /transfers` takes `status`, `page`, `perPage`.

## Balances and ledger

| Method | Path | Scope |
| --- | --- | --- |
| GET | `/balances` | `balances:read` |
| GET | `/ledger` | `balances:read` |

`/balances` returns `{ balances: [{ currency, available, pending,
availableFormatted, pendingFormatted, updatedAt }] }`.

`/ledger` takes `currency`, `page`, `perPage` (default 50) and returns
paginated entries: `id`, `type`, `currency`, `amount`, `amountFormatted`,
`balanceAfter`, `description`, `transactionId`, `transferId`, `refundId`,
`createdAt`.

## Subaccounts

| Method | Path | Scope |
| --- | --- | --- |
| GET | `/subaccounts` | `subaccounts:read` |
| POST | `/subaccounts` | `subaccounts:write` |
| POST | `/subaccounts/{id}/settle` | `subaccounts:write` |

`POST /subaccounts`: `name` (required), `currency` (required),
`sharePercent` (required, 0.01–100), `code`, `settlementType`
(`MOBILE_MONEY`, `BANK_ACCOUNT`, `CRYPTO_WALLET`), `settlementDetails`.
Use the subaccount's `code` as `subaccountCode` on a charge.

`POST /subaccounts/{id}/settle` pays out what is held and returns
`{ transfer, subaccount }`, or `422 nothing_held`.

## Checkout sessions

| Method | Path | Scope |
| --- | --- | --- |
| POST | `/checkout-sessions` | `checkout:write` |
| GET | `/checkout-sessions/{id}` | `checkout:write` |

`POST /checkout-sessions`: `amount`, `currency` (required), `description`,
`methods`, `customer` (`email`, `name`, `phone`), `successUrl`, `cancelUrl`,
`metadata`, `callbackUrl`, `expiresInMinutes` (5–1440, default 30), `gateway`
(optional; one id from `GET /gateways`, as on `POST /charges`). Returns
`{ session }` with `url` to send the payer to.

`GET /checkout-sessions/{id}` returns `{ session, charge }` (`charge` is
`null` until paid).

## Payment links

| Method | Path | Scope |
| --- | --- | --- |
| POST | `/links` | `links:write` |
| GET | `/links` | `links:read` |
| GET | `/links/{id}` | `links:read` (id or slug) |
| POST | `/links/{id}/deactivate` | `links:write` |

`POST /links`: `title`, `currency` (required), `amount` (omit to let the
payer choose), `minAmount`, `description`, `slug`, `methods`, `singleUse`,
`redirectUrl`.

## Invoices

| Method | Path | Scope |
| --- | --- | --- |
| POST | `/invoices` | `invoices:write` |
| GET | `/invoices` | `invoices:read` (filter `status`: `DRAFT`, `SENT`, `PAID`, `VOID`) |
| GET | `/invoices/{id}` | `invoices:read` (id or invoice number) |
| POST | `/invoices/{id}/send` | `invoices:write` |

`POST /invoices`: `currency`, `customer` (`email` and `name` required,
`address`), `items[]` (`description`, `quantity`, `unitPrice`), `taxPercent`
(`18` = 18%; the older `taxBp` takes the rate times 100), `dueDate`, `notes`, `send`.

## Customers

| Method | Path | Scope |
| --- | --- | --- |
| POST | `/customers` | `customers:write` |
| GET | `/customers` | `customers:read` (filter `email`) |
| GET | `/customers/{id}` | `customers:read` |

`POST /customers`: `email` (required), `name`, `phone`, `metadata`.

## Bill payments (live keys only)

| Method | Path | Scope |
| --- | --- | --- |
| GET | `/bills/billers` | `bills:read` (filters `category`, `country`, `q`) |
| GET | `/bills/billers/{id}` | `bills:read` |
| POST | `/bills/quote` | `bills:read` — `billerId`, `amount` → `{ quote }` |
| POST | `/bills/lookup` | `bills:read` — `billerId`, `details` → `{ lookup }` |
| POST | `/bills/payments` | `bills:write` — **Idempotency-Key required** |
| GET | `/bills/payments` | `bills:read` (filters `status`, `billerId`) |
| GET | `/bills/payments/{id}` | `bills:read` |

`POST /bills/payments`: `billerId`, `amount`, `details` (required),
`customerName`, `expectedFee`. Test keys get `403 live_key_required`.

## Bulk SMS (live keys only)

| Method | Path | Scope |
| --- | --- | --- |
| GET | `/sms/sender-ids/fee` | `sms:read` |
| GET | `/sms/sender-ids` | `sms:read` |
| POST | `/sms/sender-ids` | `sms:write` — `senderId` (3–11), `justification`, `expectedFee` |
| GET | `/sms/sender-ids/{id}` | `sms:read` |
| GET | `/sms/credits` | `sms:read` |
| POST | `/sms/quote` | `sms:read` — `body` |
| POST | `/sms/messages` | `sms:write` — `senderId`, `recipients` (up to 1,000), `body` |

## Headers

| Header | Direction | Purpose |
| --- | --- | --- |
| `Authorization` | request | `Bearer sk_…`. Required. |
| `Content-Type` | request | `application/json` |
| `Idempotency-Key` | request | Up to 120 characters. Any POST. |
| `Idempotency-Replayed` | response | `true` when the response is a stored replay. |
| `X-Api-Version` | response | The API version. |

## Rate limits

Requests are counted per key per minute. Over the limit the API answers
`429` with `error.code` `rate_limited` and `error.details.retryAfter` in
seconds.
