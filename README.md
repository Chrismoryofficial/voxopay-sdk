<p align="center">
  <img src="docs/assets/banner.svg" alt="VoxoPay integration kit: PHP, Node.js and Python" width="100%">
</p>

<p align="center">
  <a href="https://github.com/Chrismoryofficial/voxopay-sdk/actions/workflows/tests.yml"><img src="https://github.com/Chrismoryofficial/voxopay-sdk/actions/workflows/tests.yml/badge.svg" alt="tests"></a>
  <a href="LICENSE"><img src="https://img.shields.io/badge/license-MIT-0f172a" alt="MIT license"></a>
  <img src="docs/assets/badges/php.svg" alt="PHP 8.1+">
  <img src="docs/assets/badges/node.svg" alt="Node.js 18+">
  <img src="docs/assets/badges/python.svg" alt="Python 3.9+">
</p>

# VoxoPay integration kit

Client libraries, examples and notes for integrating a server with the
**VoxoPay** payment gateway API.

VoxoPay is a payment gateway that puts one API in front of several payment
providers. It takes payments by mobile money (USSD push), card, bank transfer
and stablecoin, pays money out, and notifies your server through signed
webhooks. It routes each payment between the providers it has configured by
country, currency, method and provider health.

This repository contains:

| Path | What it is |
| --- | --- |
| [`php/`](php) | PHP 8.1+ client (`ext-curl`, no other dependencies) |
| [`node/`](node) | Node.js 18+ / TypeScript client (global `fetch`, no runtime dependencies, ESM with types) |
| [`python/`](python) | Python 3.9+ client (standard library only) |
| [`examples/`](examples) | Runnable examples: charges, hosted checkout, payment links, invoices, payouts, refunds, and webhooks in Express, Next.js, Laravel, Flask, FastAPI and Django, plus webhook verifiers for Go, Ruby, Java, C# and the shell |
| [`docs/api-reference.md`](docs/api-reference.md) | Every public endpoint, its scope and its fields |

All three clients have the same shape, the same retry rules and the same
webhook helper.

> **Base URL.** The clients talk to `https://voxopay.com` by default and add
> `/v1` themselves. Pass `base_url` / `baseUrl` only if you use a different
> VoxoPay address.

---

## Contents

- [Quick start](#quick-start)
- [Authentication: test and live keys](#authentication-test-and-live-keys)
- [Amounts](#amounts)
- [Creating a charge](#creating-a-charge)
- [Checking a charge's status](#checking-a-charges-status)
- [Webhooks and signature verification](#webhooks-and-signature-verification)
- [Idempotency and retries](#idempotency-and-retries)
- [Errors](#errors)
- [Testing with the simulator](#testing-with-the-simulator)
- [What each client covers](#what-each-client-covers)
- [Official documentation](#official-documentation)

---

## Quick start

<img src="docs/assets/payment-flow.svg" alt="How a payment flows: your server creates a charge, the payer approves it, VoxoPay sends a signed webhook, your server fulfils the order" width="100%">

1. Sign in to your VoxoPay dashboard and create a key pair in
   **Settings → API keys**. Copy the **secret** key (`sk_test_…`) when it is
   shown; it is shown once.
2. Store it in your server's environment, for example `VOXOPAY_SECRET_KEY`.
   Never commit it and never send it to a browser or a mobile app.
3. Check the key:

```bash
curl https://voxopay.com/v1/ping \
  -H "Authorization: Bearer $VOXOPAY_SECRET_KEY"
```

The same call with each client:

<details open><summary>PHP</summary>

```php
$voxo = new VoxoPay\Client(getenv('VOXOPAY_SECRET_KEY'), [
    'base_url' => 'https://voxopay.com',
]);
$ping = $voxo->ping();   // ['ok' => true, 'mode' => 'TEST', ...]
```
</details>

<details><summary>Node / TypeScript</summary>

```ts
import { VoxoPay } from 'voxopay';

const voxo = new VoxoPay(process.env.VOXOPAY_SECRET_KEY!, { baseUrl: 'https://voxopay.com' });
const ping = await voxo.ping(); // { ok: true, mode: 'TEST', ... }
```
</details>

<details><summary>Python</summary>

```python
from voxopay import VoxoPay

voxo = VoxoPay(os.environ["VOXOPAY_SECRET_KEY"], base_url="https://voxopay.com")
ping = voxo.ping()  # {"ok": True, "mode": "TEST", ...}
```
</details>

## Authentication: test and live keys

Send the secret key as a bearer token on every request:

```
Authorization: Bearer sk_test_xxx
```

| Prefix | Use |
| --- | --- |
| `sk_test_` | Server-side, test mode. Routes to the built-in simulator; moves no real money. |
| `sk_live_` | Server-side, live mode. Moves real money. |
| `pk_test_` / `pk_live_` | Publishable keys a browser may see. **Not** accepted by these clients. |

The key decides the mode: a test key can only touch test data and a live key
only live data, whatever the request body says. Keys can be limited to
**scopes** (for example `charges:write` without `transfers:write`) and pinned
to an **IP allowlist**; a request outside either is refused with `403`.

Live keys need live API access on the business (see *Verification* in the
official docs). Test keys work for everyone.

## Amounts

**Write amounts as strings, the way you would say them.**

| Currency | You send | It means |
| --- | --- | --- |
| USD | `"12.50"` | 12.50 dollars |
| TZS | `"250000"` | 250,000 shillings |
| USDC | `"1.50"` | 1.50 USDC |

- Don't send a number with a decimal point (`12.5` without quotes): the
  clients refuse it before sending, because floats can't hold money exactly.
- A whole number without quotes is read in the currency's smallest unit, so
  `1250` in USD is 12.50. Older integrations work this way and still do.
  Pick one style: in USD, `"1250"` and `1250` are a hundred times apart.
- Responses give `amount` as an integer in the smallest unit (for maths) and
  `amountFormatted` (`"12.50"`, for display).
- Rates are plain percentages where the API offers a `...Percent` field
  (`taxPercent: 18` is 18%). Fields ending in `Bp` take the percentage times
  100 (`150` is 1.5%).

## Creating a charge

```php
$result = $voxo->charges->create([
    'amount'      => 250000,
    'currency'    => 'TZS',
    'method'      => 'MOBILE_MONEY',                // CARD, MOBILE_MONEY, BANK_TRANSFER, STABLECOIN
    'customer'    => ['phone' => '255700000000'],   // international form, no plus
    'network'     => 'MPESA',
    'reference'   => 'order-10482',                 // yours, unique per business
    'description' => 'Order 10482',
    'metadata'    => ['order_id' => '10482'],       // returned on every webhook
    'callbackUrl' => 'https://your-site.example/webhooks/voxopay',
], 'order-10482');                                  // Idempotency-Key

$charge = $result['charge'];
```

```ts
const { charge } = await voxo.charges.create(
  { amount: '250000', currency: 'TZS', method: 'MOBILE_MONEY', customer: { phone: '255700000000' }, reference: 'order-10482' },
  { idempotencyKey: 'order-10482' },
);
```

```python
charge = voxo.charges.create(
    {"amount": "250000", "currency": "TZS", "method": "MOBILE_MONEY",
     "customer": {"phone": "255700000000"}, "reference": "order-10482"},
    idempotency_key="order-10482",
)["charge"]
```

Request fields (as the API reads them): `amount`, `currency`, `method`,
`customer` (`phone`, `name`, `email`), `country`, `network`, `reference`,
`description`, `metadata`, `returnUrl`, `callbackUrl`, `subaccountCode`,
`gateway`. A `MOBILE_MONEY` charge needs `customer.phone`.

### The reply is usually PENDING, not paid

The reply carries `charge.status` and `charge.nextAction`, which says what the
payer still has to do. Handle all three types, because which one you get
depends on the country and method:

| `nextAction.type` | What to do |
| --- | --- |
| `ussd` | A prompt is on the payer's phone. Show `text` and wait. |
| `display_instructions` | Show `title`, `text` and `reference` (e.g. bank transfer details). |
| `redirect` | Send the payer to `url` (cards; some mobile-money countries). |

**Never release goods on a `PENDING` reply.** Wait for the `charge.succeeded`
webhook, or check the charge.

### Phone numbers and country

For mobile money, send the phone in international form (`254…`, `255…`). The
dialling code decides which country, and therefore which provider, the
payment goes to. A phone that contradicts `country` is refused with `422`
`country_mismatch` and nothing is charged. `GET /v1/methods?country=KE`
(`paymentMethods('KE')`) lists what can actually be charged right now.

### Hosted checkout

If you would rather not handle methods and pending states yourself, create a
checkout session and send the payer to `session.url`:

```ts
const { session } = await voxo.checkoutSessions.create({
  amount: '49.99', currency: 'USD', description: 'Pro plan, annual',
  successUrl: 'https://your-site.example/thanks', cancelUrl: 'https://your-site.example/cart',
});
```

Fulfil on the webhook, not on the return to `successUrl`.

## Checking a charge's status

```php
$charge = $voxo->charges->retrieve('ch_xxx')['charge'];   // by id or by your reference
$voxo->charges->sync('ch_xxx');                           // ask the provider again
```

| Status | Meaning | What to do |
| --- | --- | --- |
| `PENDING` | Waiting on the payer | Nothing yet |
| `SUCCEEDED` | Paid | Fulfil |
| `FAILED` | Declined, expired or refused by the provider; see `failureCode` / `failureMessage` | Offer to retry |
| `CANCELLED` | The payer declined the prompt | Offer to retry |
| `REFUNDED` / `PARTIALLY_REFUNDED` | Refunded after payment | — |

`charges.sync(id)` (`POST /v1/charges/{id}/sync`) is useful when a webhook was
missed, or on localhost where webhooks cannot reach you. It is read-only in
effect: a charge that is already final does not change.

## Webhooks and signature verification

<img src="docs/assets/webhook-signature.svg" alt="Checking a webhook signature: HMAC-SHA256 of the timestamp, a dot and the raw body, compared in constant time" width="100%">

Add an endpoint in **Settings → Webhooks**, or pass `callbackUrl` on a charge
or payout. Each event is POSTed as JSON:

```json
{
  "id": "…",
  "type": "charge.succeeded",
  "mode": "TEST",
  "createdAt": "…",
  "data": { "charge": { "id": "…", "status": "SUCCEEDED", "…": "…" } }
}
```

Headers sent with each delivery:

| Header | Value |
| --- | --- |
| `X-Voxo-Signature` | `t=<unix seconds>,v1=<hex HMAC-SHA256>` |
| `X-Voxo-Event` | The event type |
| `X-Voxo-Event-Id` | The event id; deduplicate on it |
| `X-Voxo-Delivery` | This delivery attempt's id |
| `X-Voxo-Attempt` | Attempt number, from 1 |

The signature is HMAC-SHA256 over the string `"<t>.<raw request body>"`, keyed
with the endpoint's signing secret (or your **callback signing secret** for a
`callbackUrl`). Each client verifies it in constant time and rejects
timestamps more than 300 seconds away:

```php
$event = VoxoPay\Webhook::constructEvent(
    file_get_contents('php://input'),          // raw body
    $_SERVER['HTTP_X_VOXO_SIGNATURE'] ?? null,
    getenv('VOXOPAY_WEBHOOK_SECRET'),
);
```

```ts
import { constructEvent } from 'voxopay';
const event = constructEvent(rawBodyBuffer, req.headers['x-voxo-signature'], process.env.VOXOPAY_WEBHOOK_SECRET!);
```

```python
from voxopay import construct_event
event = construct_event(raw_body_bytes, request.headers.get("X-Voxo-Signature"), os.environ["VOXOPAY_WEBHOOK_SECRET"])
```

Rules that matter:

- **Use the raw body.** Parsing and re-encoding JSON changes the bytes, and
  the signature stops matching. In Express use `express.raw()`; in Flask
  `request.get_data()`; in Django `request.body`.
- **Expect duplicates and reordering.** Store `event.id` and skip one you have
  already processed.
- **Return 2xx quickly**, then do the slow work. Failed deliveries are retried
  with backoff for about a day.
- To accept two secrets during a rotation, pass a list of secrets.

Event types the API can send (also returned by `GET /v1/events`):

`charge.pending`, `charge.succeeded`, `charge.failed`, `charge.cancelled`,
`refund.succeeded`, `refund.failed`, `transfer.pending`, `transfer.succeeded`,
`transfer.failed`, `order.paid`, `order.fulfilled`, `invoice.paid`,
`invoice.sent`, `deposit.credited`, `subaccount.settled`,
`sender_id.approved`, `sender_id.rejected`, `bill.succeeded`, `bill.failed`.

See the [`examples/`](examples) folder for complete receivers.

## Idempotency and retries

Every `POST` accepts an `Idempotency-Key` header (up to 120 characters). The
first successful response is stored and replayed for any repeat of the same
key, so a retry after a timeout cannot create a second charge or payout.

- Key it on something stable from your own system: an order id, a
  withdrawal id. **Not** a random value per attempt.
- Reusing a key with a **different** body is refused with `409`.
- A repeat that arrives while the first is still running gets `409`
  `idempotency_in_progress`; wait and retry.
- Only successful responses are stored. A request that failed can be retried
  with the same key.
- Bill payments (`POST /v1/bills/payments`) are refused without a key.

**How the clients retry.** This is deliberately conservative, because a
duplicate charge is worse than a failed one:

| Request | Retried automatically? |
| --- | --- |
| `GET` | Yes, on network errors, `429` and `5xx` (default 2 extra attempts, exponential backoff with jitter; `429` honours the wait the API returns) |
| `POST` **with** an idempotency key | Yes, same conditions, same key and same body on every attempt |
| `POST` **without** an idempotency key | **Never.** A network error raises a connection error that says the outcome is unknown. |

Set `max_retries` / `maxRetries` to `0` to turn retries off.

## Errors

Every failure has the same shape:

```json
{ "error": { "code": "country_mismatch", "message": "…", "details": { } } }
```

Server errors (`5xx`) also carry `error.reference`; quote it to support.
**Branch on `code`, never on `message`.**

| HTTP | PHP | Node | Python |
| --- | --- | --- | --- |
| 400, 422 | `InvalidRequestException` | `InvalidRequestError` | `InvalidRequestError` |
| 401 | `AuthenticationException` | `AuthenticationError` | `AuthenticationError` |
| 403 | `PermissionException` | `PermissionError` | `PermissionDeniedError` |
| 404 | `NotFoundException` | `NotFoundError` | `NotFoundError` |
| 409 | `ConflictException` | `ConflictError` | `ConflictError` |
| 429 | `RateLimitException` | `RateLimitError` | `RateLimitError` |
| 5xx | `ServerException` | `ServerError` | `ServerError` |
| no response | `ConnectionException` | `VoxoPayConnectionError` | `VoxoPayConnectionError` |

All API errors expose the HTTP status, the `code`, the `details` and the
`reference`. Validation failures (`422` `validation_failed`) list the problem
fields in `details.fields`.

Codes worth handling by name include `country_mismatch`, `phone_required`,
`no_route`, `gateway_unknown` (`details.available` lists valid gateways),
`gateway_unavailable` (`details.reason` says why), `scope_missing`,
`ip_not_allowed`, `live_not_enabled`, `live_key_required`,
`insufficient_balance`, `verification_required` (payouts need a verified
account), `duplicate_reference`, `idempotency_key_reused` and
`idempotency_in_progress`.

## Testing with the simulator

With an `sk_test_` key, payments go to a simulator, and the **last two digits
of the amount** pick the outcome:

| Amount ends in | Result |
| --- | --- |
| `00` | Succeeds immediately |
| `01` | Fails immediately |
| `03` | Pending, then fails |
| `04` | Returns a redirect you must follow |
| `05` | The provider is unavailable (exercises failover) |
| anything else | Pending, then succeeds after a few seconds |

Test the pending path on purpose (an amount not ending in `00`) so your code
never treats `PENDING` as paid. Simulated webhooks are signed exactly like
live ones.

To test your own webhook handler offline, each client can build a valid
header: `Webhook::generateTestHeader()`, `generateTestHeader()`,
`generate_test_header()`.

## What each client covers

| Area | Endpoints | PHP / Node | Python |
| --- | --- | --- | --- |
| Reference data | `/ping`, `/methods`, `/gateways`, `/rates`, `/convert`, `/events` | `ping()`, `paymentMethods()`, `gateways()`, `rates()`, `convert()`, `eventTypes()` | `ping()`, `payment_methods()`, `gateways()`, `rates()`, `convert()`, `event_types()` |
| Charges and refunds | `/charges…` | `charges.create/retrieve/list/sync/refund/listRefunds` | `charges.create/retrieve/list/sync/refund/list_refunds` |
| Payouts | `/transfers…` | `transfers.create/retrieve/list/quote` | same |
| Balances | `/balances`, `/ledger` | `balances.list/ledger` | same |
| Subaccounts | `/subaccounts…` | `subaccounts.list/create/settle` | same |
| Checkout | `/checkout-sessions…` | `checkoutSessions.create/retrieve` | `checkout_sessions.create/retrieve` |
| Payment links | `/links…` | `links.create/retrieve/list/deactivate` | same |
| Invoices | `/invoices…` | `invoices.create/retrieve/list/send` | same |
| Customers | `/customers…` | `customers.create/retrieve/list` | same |
| Bill payments (live keys) | `/bills…` | `bills.billers/biller/quote/lookup/pay/payment/payments` | same |
| Bulk SMS (live keys) | `/sms…` | `sms.senderIdFee/senderIds/senderId/requestSenderId/credits/quote/send` | `sms.sender_id_fee/…` |
| Webhooks | — | `Webhook::constructEvent` / `constructEvent` | `construct_event` |

Anything not wrapped can be called with the low-level `request()` method on
each client, which applies the same authentication, error mapping and retry
rules.

Field names in request bodies and query strings are passed through
unchanged; use the names in [`docs/api-reference.md`](docs/api-reference.md).

## Official documentation

The reference lives on every VoxoPay site under `/docs`:

- `https://voxopay.com/docs/getting-started`
- `https://voxopay.com/docs/authentication`
- `https://voxopay.com/docs/create-a-charge`
- `https://voxopay.com/docs/countries-and-which-gateway-gets-it`
- `https://voxopay.com/docs/idempotency`
- `https://voxopay.com/docs/webhooks`
- `https://voxopay.com/docs/errors`
- `https://voxopay.com/docs/testing`

If the behaviour you see differs from this repository, the API is the source
of truth; please open an issue.

## Running the tests

All three suites run offline against fake transports; they never call the
real API.

```bash
php php/tests/run.php
cd node && npm test          # Node 22.6+ runs the TypeScript tests directly
cd python && python -m unittest discover -s tests
```

## License

[MIT](LICENSE)
