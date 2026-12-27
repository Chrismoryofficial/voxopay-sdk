<?php

/*
 * A webhook receiver. Point your endpoint (or a charge's callbackUrl) here.
 *
 *   VOXOPAY_WEBHOOK_SECRET=whsec_xxx php -S 127.0.0.1:8000 examples/php/webhook.php
 */

declare(strict_types=1);

require __DIR__ . '/../../php/vendor/autoload.php';

use VoxoPay\Exception\SignatureVerificationException;
use VoxoPay\Webhook;

$rawBody = (string) file_get_contents('php://input');   // the raw body, never re-encoded JSON
$header = $_SERVER['HTTP_X_VOXO_SIGNATURE'] ?? null;

try {
    $event = Webhook::constructEvent($rawBody, $header, (string) getenv('VOXOPAY_WEBHOOK_SECRET'));
} catch (SignatureVerificationException $e) {
    http_response_code(400);
    exit;
}

// Deliveries can repeat. Store $event['id'] and skip ones you have seen.
// if (already_processed($event['id'])) { http_response_code(200); exit; }

switch ($event['type']) {
    case 'charge.succeeded':
        $charge = $event['data']['charge'];
        // mark_order_paid($charge['reference'], $charge['amount'], $charge['currency']);
        break;
    case 'charge.failed':
    case 'charge.cancelled':
        // offer the payer another attempt
        break;
    case 'transfer.succeeded':
    case 'transfer.failed':
        // update the withdrawal in your own ledger
        break;
}

// Answer 2xx quickly; do slow work afterwards.
http_response_code(200);
