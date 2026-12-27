<?php

/**
 * Refund a charge, fully or in part.
 *
 *   VOXOPAY_SECRET_KEY=sk_test_xxx php examples/php/refund.php order-10482 5000
 */

declare(strict_types=1);

require __DIR__ . '/../../php/vendor/autoload.php';

$voxo = new VoxoPay\Client((string) getenv('VOXOPAY_SECRET_KEY'));

$charge = $argv[1] ?? 'order-10482';           // the charge id, or your own reference
$amount = isset($argv[2]) ? (int) $argv[2] : null;

$params = ['reason' => 'Item out of stock'];
if ($amount !== null) {
    $params['amount'] = $amount;               // leave out for a full refund
}

$result = $voxo->charges->refund($charge, $params, 'refund-' . $charge . '-' . ($amount ?? 'full'));

echo "Refund {$result['refund']['id']}: {$result['refund']['status']}\n";
echo "Charge is now {$result['charge']['status']}, refunded {$result['charge']['amountRefunded']}\n";
