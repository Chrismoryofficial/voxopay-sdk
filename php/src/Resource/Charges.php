<?php

declare(strict_types=1);

namespace VoxoPay\Resource;

/** /v1/charges — taking payments, and refunding them. */
final class Charges extends AbstractResource
{
    /**
     * POST /v1/charges. Returns ['charge' => [...]].
     *
     * A new charge is usually PENDING: do not fulfil until charge.succeeded
     * arrives or retrieve() says SUCCEEDED. Pass an idempotency key derived
     * from your order id so a retry can never charge twice.
     *
     * @param array<string,mixed> $params amount, currency, method, customer, country, network,
     *                                    reference, description, metadata, returnUrl, callbackUrl,
     *                                    subaccountCode, gateway
     */
    public function create(array $params, ?string $idempotencyKey = null): array
    {
        return $this->client->request('POST', '/charges', [], $params, $idempotencyKey);
    }

    /** GET /v1/charges/{id} — by charge id or by your own reference. */
    public function retrieve(string $id): array
    {
        return $this->client->request('GET', '/charges/' . self::id($id));
    }

    /**
     * GET /v1/charges, newest first. Returns ['data' => [...], 'meta' => [...]].
     *
     * @param array<string,mixed> $params status, method, currency, customerId, from, to, page, perPage
     */
    public function list(array $params = []): array
    {
        return $this->client->request('GET', '/charges', $params);
    }

    /** POST /v1/charges/{id}/sync — ask the provider again, for a missed webhook. */
    public function sync(string $id): array
    {
        return $this->client->request('POST', '/charges/' . self::id($id) . '/sync', [], []);
    }

    /**
     * POST /v1/charges/{id}/refunds. Omit amount for a full refund.
     * Returns ['refund' => [...], 'charge' => [...]].
     *
     * @param array{amount?: int|string, reason?: string} $params
     */
    public function refund(string $id, array $params = [], ?string $idempotencyKey = null): array
    {
        return $this->client->request('POST', '/charges/' . self::id($id) . '/refunds', [], $params, $idempotencyKey);
    }

    /** GET /v1/charges/{id}/refunds. Returns ['refunds' => [...]]. */
    public function listRefunds(string $id): array
    {
        return $this->client->request('GET', '/charges/' . self::id($id) . '/refunds');
    }
}
