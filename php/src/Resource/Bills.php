<?php

declare(strict_types=1);

namespace VoxoPay\Resource;

/** /v1/bills — pay billers from your balance. Live keys only. */
final class Bills extends AbstractResource
{
    /**
     * GET /v1/bills/billers. Returns ['billers' => [...], 'categories' => [...]].
     *
     * @param array<string,mixed> $params category, country, q
     */
    public function billers(array $params = []): array
    {
        return $this->client->request('GET', '/bills/billers', $params);
    }

    public function biller(string $id): array
    {
        return $this->client->request('GET', '/bills/billers/' . self::id($id));
    }

    /** POST /v1/bills/quote. Returns ['quote' => [...]]. */
    public function quote(string $billerId, int|string $amount): array
    {
        return $this->client->request('POST', '/bills/quote', [], ['billerId' => $billerId, 'amount' => $amount]);
    }

    /**
     * POST /v1/bills/lookup — the account holder's name, where the biller supports it.
     *
     * @param array<string,string> $details
     */
    public function lookup(string $billerId, array $details): array
    {
        return $this->client->request('POST', '/bills/lookup', [], ['billerId' => $billerId, 'details' => $details]);
    }

    /**
     * POST /v1/bills/payments. The API refuses a payment without an
     * Idempotency-Key, so it is a required argument here.
     *
     * @param array<string,mixed> $params billerId, amount, details, customerName, expectedFee
     */
    public function pay(array $params, string $idempotencyKey): array
    {
        return $this->client->request('POST', '/bills/payments', [], $params, $idempotencyKey);
    }

    public function payment(string $id): array
    {
        return $this->client->request('GET', '/bills/payments/' . self::id($id));
    }

    /** @param array<string,mixed> $params status, billerId, page, perPage */
    public function payments(array $params = []): array
    {
        return $this->client->request('GET', '/bills/payments', $params);
    }
}
