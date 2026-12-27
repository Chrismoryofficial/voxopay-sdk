<?php

/**
 * Webhooks in Laravel.
 *
 * 1. composer require the client (see the repository README).
 * 2. .env:  VOXOPAY_WEBHOOK_SECRET=whsec_xxx
 *    config/services.php:  'voxopay' => ['webhook_secret' => env('VOXOPAY_WEBHOOK_SECRET')],
 * 3. routes/web.php or routes/api.php:
 *      Route::post('/webhooks/voxopay', \App\Http\Controllers\VoxoPayWebhookController::class);
 * 4. Exclude that path from CSRF checks (bootstrap/app.php in Laravel 11+):
 *      ->withMiddleware(fn ($m) => $m->validateCsrfTokens(except: ['webhooks/voxopay']))
 */

namespace App\Http\Controllers;

use App\Models\Order;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;
use VoxoPay\Exception\SignatureVerificationException;
use VoxoPay\Webhook;

class VoxoPayWebhookController extends Controller
{
    public function __invoke(Request $request): Response
    {
        try {
            $event = Webhook::constructEvent(
                $request->getContent(),                 // the raw body, not $request->all()
                $request->header('X-Voxo-Signature'),
                (string) config('services.voxopay.webhook_secret'),
            );
        } catch (SignatureVerificationException) {
            return response('', 400);
        }

        // Deliveries can repeat. Handle each event id once (a unique column works too).
        if (!Cache::add('voxopay-event:' . $event['id'], true, now()->addDays(7))) {
            return response('', 200);
        }

        match ($event['type']) {
            'charge.succeeded' => $this->paid($event['data']['charge']),
            'charge.failed', 'charge.cancelled' => $this->notPaid($event['data']['charge']),
            default => null,
        };

        return response('', 200);
    }

    private function paid(array $charge): void
    {
        // Match on your own reference, and check the amount and currency you expected.
        $order = Order::where('reference', $charge['reference'])->first();

        if ($order !== null && $order->amount === $charge['amount'] && $order->currency === $charge['currency']) {
            $order->markPaid($charge['id']);   // queue emails and shipping here, not before answering
        }
    }

    private function notPaid(array $charge): void
    {
        Order::where('reference', $charge['reference'])->update(['payment_status' => strtolower($charge['status'])]);
    }
}
