<?php

/*
 * Create a mobile-money charge, then check its status.
 *
 *   cd php && composer install        # or use the autoloader below
 *   VOXOPAY_SECRET_KEY=sk_test_xxx VOXOPAY_BASE_URL=https://voxopay.com \
 *     php ../examples/php/create_charge.php
 */

declare(strict_types=1);

require __DIR__ . '/../../php/vendor/autoload.php';

use VoxoPay\Client;
use VoxoPay\Exception\ApiException;

$voxo = new Client((string) getenv('VOXOPAY_SECRET_KEY'), [
    'base_url' => getenv('VOXOPAY_BASE_URL') ?: Client::DEFAULT_BASE_URL,
]);

$orderId = 'order-' . ($argv[1] ?? '10482');

try {
    $result = $voxo->charges->create([
        'amount' => 250000,                  // TZS has no minor unit: this is TZS 250,000
        'currency' => 'TZS',
        'method' => 'MOBILE_MONEY',
        'customer' => ['phone' => '255700000000'], // international form, no plus
        'network' => 'MPESA',
        'reference' => $orderId,
        'description' => 'Order ' . $orderId,
        'metadata' => ['order_id' => $orderId],
    ], $orderId);                             // idempotency key: stable per order
} catch (ApiException $e) {
    fwrite(STDERR, sprintf("Refused: %s (%s)\n", $e->getErrorCode(), $e->getMessage()));
    exit(1);
}

$charge = $result['charge'];
echo "Charge {$charge['id']} is {$charge['status']}\n";

if (($charge['nextAction']['type'] ?? null) === 'redirect') {
    echo "Send the payer to: {$charge['nextAction']['url']}\n";
} elseif (isset($charge['nextAction']['text'])) {
    echo "Tell the payer: {$charge['nextAction']['text']}\n";
}

// PENDING is not paid. Fulfil on the charge.succeeded webhook, or poll:
$latest = $voxo->charges->retrieve($charge['id'])['charge'];
echo "Now: {$latest['status']}\n";
