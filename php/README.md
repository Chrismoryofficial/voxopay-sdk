# voxopay/voxopay-php

PHP 8.1+ client for the VoxoPay payment gateway API. Needs only `ext-curl`
and `ext-json`.

Install it from GitHub (it is not on Packagist):

```bash
composer config repositories.voxopay vcs https://github.com/Chrismoryofficial/voxopay-sdk
composer require voxopay/voxopay-php:dev-main
```

```php
use VoxoPay\Client;
use VoxoPay\Exception\ApiException;

$voxo = new Client(getenv('VOXOPAY_SECRET_KEY'), [
    'base_url' => 'https://voxopay.com', // /v1 is added for you
    // 'timeout' => 30.0, 'max_retries' => 2,
]);

try {
    $charge = $voxo->charges->create([
        'amount' => '250000',
        'currency' => 'TZS',
        'method' => 'MOBILE_MONEY',
        'customer' => ['phone' => '255700000000'],
        'reference' => 'order-10482',
    ], 'order-10482')['charge'];                 // second argument: Idempotency-Key
} catch (ApiException $e) {
    error_log($e->getErrorCode() . ': ' . $e->getMessage());
}
```

Webhooks:

```php
$event = VoxoPay\Webhook::constructEvent(
    file_get_contents('php://input'),
    $_SERVER['HTTP_X_VOXO_SIGNATURE'] ?? null,
    getenv('VOXOPAY_WEBHOOK_SECRET'),
); // throws SignatureVerificationException
```

Resources: `charges`, `transfers`, `balances`, `subaccounts`,
`checkoutSessions`, `links`, `invoices`, `customers`, `bills`, `sms`, plus
`ping()`, `paymentMethods()`, `gateways()`, `rates()`, `convert()`,
`eventTypes()` and the low-level `request()`.

Only GET requests and requests with an idempotency key are retried.

Tests: `php tests/run.php` (offline, no dependencies).

See the [repository README](../README.md) for the full guide.
