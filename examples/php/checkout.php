<?php

/**
 * Hosted checkout, in one file: a "Pay" button, the redirect to VoxoPay, and
 * the page the payer comes back to.
 *
 *   VOXOPAY_SECRET_KEY=sk_test_xxx php -S 127.0.0.1:8000 examples/php/checkout.php
 *   open http://127.0.0.1:8000
 *
 * The return page checks the session with the API before it says "paid":
 * a redirect alone proves nothing, anyone can type that address.
 */

declare(strict_types=1);

require __DIR__ . '/../../php/vendor/autoload.php';

use VoxoPay\Client;
use VoxoPay\Exception\ApiException;

$voxo = new Client((string) getenv('VOXOPAY_SECRET_KEY'));
$self = 'http://' . ($_SERVER['HTTP_HOST'] ?? '127.0.0.1:8000');
$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);

// In your shop this is a row in your orders table.
$order = ['id' => '10482', 'amount' => 45000, 'currency' => 'TZS', 'title' => '2 x School uniform'];

if ($path === '/pay' && ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    try {
        $session = $voxo->checkoutSessions->create([
            'amount' => $order['amount'],
            'currency' => $order['currency'],
            'description' => $order['title'],
            'successUrl' => $self . '/return?order=' . $order['id'],
            'cancelUrl' => $self . '/',
            'metadata' => ['orderId' => $order['id']],
        ], 'checkout-' . $order['id'])['session'];   // one session per order, even on a double click
    } catch (ApiException $e) {
        http_response_code(502);
        exit('Payment could not start: ' . htmlspecialchars($e->getMessage()));
    }

    // Keep $session['id'] with the order, so the return page can look it up.
    file_put_contents(sys_get_temp_dir() . '/voxopay-order-' . $order['id'], $session['id']);
    header('Location: ' . $session['url'], true, 303);
    exit;
}

if ($path === '/return') {
    $sessionId = (string) @file_get_contents(sys_get_temp_dir() . '/voxopay-order-' . $order['id']);
    $result = $sessionId !== '' ? $voxo->checkoutSessions->retrieve($sessionId) : ['charge' => null];
    $paid = ($result['charge']['status'] ?? null) === 'SUCCEEDED';

    echo $paid
        ? '<h1>Thank you, your payment is confirmed</h1>'
        : '<h1>We are waiting for your payment</h1><p>This page will say so once it is confirmed. <a href="/return">Check again</a></p>';
    exit;
}

?>
<!doctype html>
<meta charset="utf-8">
<title>Order <?= htmlspecialchars($order['id']) ?></title>
<h1><?= htmlspecialchars($order['title']) ?></h1>
<p><?= htmlspecialchars($order['currency']) ?> <?= number_format($order['amount']) ?></p>
<form method="post" action="/pay"><button>Pay</button></form>
