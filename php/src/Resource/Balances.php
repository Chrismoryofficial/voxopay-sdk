<?php

declare(strict_types=1);

namespace VoxoPay\Resource;

/** /v1/balances and /v1/ledger. */
final class Balances extends AbstractResource
{
    /** GET /v1/balances. Returns ['balances' => [...]]. */
    public function list(): array
    {
        return $this->client->request('GET', '/balances');
    }

    /**
     * GET /v1/ledger, newest first. Every entry carries balanceAfter.
     *
     * @param array<string,mixed> $params currency, page, perPage
     */
    public function ledger(array $params = []): array
    {
        return $this->client->request('GET', '/ledger', $params);
    }
}
