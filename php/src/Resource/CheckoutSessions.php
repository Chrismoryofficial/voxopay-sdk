<?php

declare(strict_types=1);

namespace VoxoPay\Resource;

/** /v1/checkout-sessions — a hosted payment page. */
final class CheckoutSessions extends AbstractResource
{
    /**
     * POST /v1/checkout-sessions. Returns ['session' => [...]]; send the payer to session.url.
     *
     * @param array<string,mixed> $params amount, currency, description, methods, customer,
     *                                    successUrl, cancelUrl, metadata, callbackUrl, expiresInMinutes, gateway
     */
    public function create(array $params, ?string $idempotencyKey = null): array
    {
        return $this->client->request('POST', '/checkout-sessions', [], $params, $idempotencyKey);
    }

    /** GET /v1/checkout-sessions/{id}. Returns ['session' => ..., 'charge' => ...|null]. */
    public function retrieve(string $id): array
    {
        return $this->client->request('GET', '/checkout-sessions/' . self::id($id));
    }
}
