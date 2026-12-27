<?php

/**
 * An invoice with line items and 18% VAT, emailed to the customer with a
 * payment link. You get invoice.paid by webhook when it is paid.
 *
 *   VOXOPAY_SECRET_KEY=sk_test_xxx php examples/php/invoice.php
 */

declare(strict_types=1);

require __DIR__ . '/../../php/vendor/autoload.php';

$voxo = new VoxoPay\Client((string) getenv('VOXOPAY_SECRET_KEY'));

$invoice = $voxo->invoices->create([
    'currency' => 'TZS',
    'customer' => ['name' => 'Asha Hassan', 'email' => 'asha@example.com'],
    'items' => [
        ['description' => 'Website design', 'quantity' => 1, 'unitPrice' => 800000],
        ['description' => 'Hosting, 12 months', 'quantity' => 12, 'unitPrice' => 15000],
    ],
    'taxBp' => 1800,               // basis points: 1800 = 18%
    'dueDate' => date('Y-m-d', strtotime('+14 days')),
    'notes' => 'Thank you for your business.',
    'send' => true,                // email it now
], 'invoice-2026-0042')['invoice'];

echo "Invoice {$invoice['number']} for {$invoice['totalFormatted']} is {$invoice['status']}\n";
