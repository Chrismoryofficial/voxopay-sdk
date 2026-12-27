# Examples

## By task

| Task | PHP | Node.js | Python | cURL |
| --- | --- | --- | --- | --- |
| Mobile money charge | [`create_charge.php`](php/create_charge.php) | [`create-charge.mjs`](node/create-charge.mjs) | [`create_charge.py`](python/create_charge.py) | [`create-charge.sh`](curl/create-charge.sh) |
| Hosted checkout, end to end | [`checkout.php`](php/checkout.php) | [`express-shop.mjs`](node/express-shop.mjs) | [`flask_shop.py`](python/flask_shop.py) | [`checkout-session.sh`](curl/checkout-session.sh) |
| Payment link | [`payment_link.php`](php/payment_link.php) | [`payment-link.mjs`](node/payment-link.mjs) | | |
| Invoice with VAT | [`invoice.php`](php/invoice.php) | | | |
| Payout to a wallet | [`payout.php`](php/payout.php) | [`payout.mjs`](node/payout.mjs) | [`payout.py`](python/payout.py) | |
| Refund | [`refund.php`](php/refund.php) | [`refund.mjs`](node/refund.mjs) | [`refund.py`](python/refund.py) | |
| Check a key | | | | [`ping.sh`](curl/ping.sh) |

## Webhooks by framework

| Framework | File |
| --- | --- |
| Plain PHP | [`php/webhook.php`](php/webhook.php) |
| Laravel | [`php/laravel/VoxoPayWebhookController.php`](php/laravel/VoxoPayWebhookController.php) |
| Node.js (no framework) | [`node/webhook-server.mjs`](node/webhook-server.mjs) |
| Express | [`node/express-shop.mjs`](node/express-shop.mjs) |
| Next.js (App Router) | [`node/nextjs/app/api/webhooks/voxopay/route.ts`](node/nextjs/app/api/webhooks/voxopay/route.ts) |
| Python (no framework) | [`python/webhook_server.py`](python/webhook_server.py) |
| Flask | [`python/flask_shop.py`](python/flask_shop.py) |
| FastAPI | [`python/fastapi_webhook.py`](python/fastapi_webhook.py) |
| Django | [`python/django_webhook.py`](python/django_webhook.py) |

A browser pay button that calls your own server is in
[`node/browser/pay-button.html`](node/browser/pay-button.html), with its server
route in [`node/nextjs/app/api/checkout/route.ts`](node/nextjs/app/api/checkout/route.ts).

## Webhook verification in other languages

No client library needed: each file is standard library only, and each
checks the shared [`test-vector.json`](test-vector.json) when run directly.
CI runs all of them on every push.

| Language | File | Run |
| --- | --- | --- |
| Go | [`other/go/verify_webhook.go`](other/go/verify_webhook.go) | `go run examples/other/go/verify_webhook.go` |
| Ruby | [`other/ruby/verify_webhook.rb`](other/ruby/verify_webhook.rb) | `ruby examples/other/ruby/verify_webhook.rb` |
| Java | [`other/java/VerifyWebhook.java`](other/java/VerifyWebhook.java) | `java examples/other/java/VerifyWebhook.java` |
| C# | [`other/csharp/VerifyWebhook.cs`](other/csharp/VerifyWebhook.cs) | `dotnet run --project examples/other/csharp` |
| Shell + openssl | [`curl/verify-webhook.sh`](curl/verify-webhook.sh) | `sh examples/curl/verify-webhook.sh` |

## Running them

They read configuration from the environment (see `.env.example` at the
repository root):

```bash
export VOXOPAY_BASE_URL=https://voxopay.com
export VOXOPAY_SECRET_KEY=sk_test_xxx       # a test key from Settings → API keys
export VOXOPAY_WEBHOOK_SECRET=whsec_xxx     # from Settings → Webhooks
```

Use a **test** key. In test mode the last two digits of the amount pick the
simulator's outcome (`…00` succeeds at once, `…01` fails, most others go
pending and then succeed), so try an amount such as `250050` to see the
pending path.

Webhooks cannot reach `localhost` directly. Use a tunnel, or call
`charges.sync(id)` to pull the latest status instead.

Setup per language:

```bash
# PHP: install the autoloader once
cd php && composer install && cd ..
php examples/php/create_charge.php

# Node: build the package once
cd node && npm install && npm run build && cd ..
node examples/node/create-charge.mjs

# Python: install the package
pip install ./python
python examples/python/create_charge.py
```
