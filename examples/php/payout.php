<?php

/**
 * Pay a supplier by mobile money from your balance: quote first, then send.
 *
 *   VOXOPAY_SECRET_KEY=sk_test_xxx php examples/php/payout.php
 */

declare(strict_types=1);

require __DIR__ . '/../../php/vendor/autoload.php';

use VoxoPay\Exception\ApiException;

$voxo = new VoxoPay\Client((string) getenv('VOXOPAY_SECRET_KEY'));

$quote = $voxo->transfers->quote(['amount' => '50000', 'currency' => 'TZS', 'method' => 'MOBILE_MONEY']);
echo "Fee {$quote['fee']}, total {$quote['total']}, available {$quote['available']}\n";

if (!$quote['sufficient']) {
    exit("Not enough balance for this payout.\n");
}

try {
    // The key is your own payout id: a retry after a timeout cannot pay twice.
    $transfer = $voxo->transfers->create([
        'amount' => '50000',
        'currency' => 'TZS',
        'method' => 'MOBILE_MONEY',
        'destination' => ['phone' => '255700000000', 'network' => 'MPESA'],
        'narration' => 'Supplier payment, invoice 311',
        'reference' => 'payout-311',
    ], 'payout-311')['transfer'];
} catch (ApiException $e) {
    exit("Refused: {$e->getErrorCode()} ({$e->getMessage()})\n");
}

// PENDING or PROCESSING is normal here; transfer.succeeded / transfer.failed follow by webhook.
echo "Transfer {$transfer['id']} is {$transfer['status']}\n";
