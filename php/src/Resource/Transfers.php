<?php

declare(strict_types=1);

namespace VoxoPay\Resource;

/** /v1/transfers — payouts from your balance. */
final class Transfers extends AbstractResource
{
    /**
     * POST /v1/transfers. Returns ['transfer' => [...]].
     *
     * Always send an idempotency key keyed on the withdrawal in your own
     * system: it is what stops a timed-out request paying somebody twice.
     *
     * @param array<string,mixed> $params amount, currency, method, destination, narration, reference, callbackUrl
     */
    public function create(array $params, ?string $idempotencyKey = null): array
    {
        return $this->client->request('POST', '/transfers', [], $params, $idempotencyKey);
    }

    /** GET /v1/transfers/{id} — by transfer id or by your own reference. */
    public function retrieve(string $id): array
    {
        return $this->client->request('GET', '/transfers/' . self::id($id));
    }

    /** @param array<string,mixed> $params status, page, perPage */
    public function list(array $params = []): array
    {
        return $this->client->request('GET', '/transfers', $params);
    }

    /**
     * POST /v1/transfers/quote — fee, total and whether the balance covers it.
     * Creates nothing.
     *
     * @param array{amount: int|string, currency: string, method: string} $params
     */
    public function quote(array $params): array
    {
        return $this->client->request('POST', '/transfers/quote', [], $params);
    }
}
