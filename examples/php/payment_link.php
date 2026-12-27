<?php

/**
 * A reusable payment link you can share on WhatsApp, Instagram or a poster.
 *
 *   VOXOPAY_SECRET_KEY=sk_test_xxx php examples/php/payment_link.php
 */

declare(strict_types=1);

require __DIR__ . '/../../php/vendor/autoload.php';

$voxo = new VoxoPay\Client((string) getenv('VOXOPAY_SECRET_KEY'));

// A fixed price. Leave out 'amount' to let the payer type it (a donation, a deposit).
$link = $voxo->links->create([
    'title' => 'Weekend safari deposit',
    'currency' => 'TZS',
    'amount' => '150000',
    'description' => 'Pays the deposit for a 2-day safari. The rest is due on arrival.',
    'redirectUrl' => 'https://your-site.example/thanks',
], 'link-safari-deposit')['link'];

echo "Share this: {$link['url']}\n";
