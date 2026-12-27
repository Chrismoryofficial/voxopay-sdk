<?php

declare(strict_types=1);

namespace VoxoPay\Resource;

/** /v1/subaccounts — split payments with a partner. */
final class Subaccounts extends AbstractResource
{
    /** GET /v1/subaccounts. Returns ['subaccounts' => [...]]. */
    public function list(): array
    {
        return $this->client->request('GET', '/subaccounts');
    }

    /**
     * POST /v1/subaccounts. Returns ['subaccount' => [...]].
     *
     * @param array<string,mixed> $params name, currency, sharePercent, code, settlementType, settlementDetails
     */
    public function create(array $params, ?string $idempotencyKey = null): array
    {
        return $this->client->request('POST', '/subaccounts', [], $params, $idempotencyKey);
    }

    /** POST /v1/subaccounts/{id}/settle — pays out what is held. Returns ['transfer' => ..., 'subaccount' => ...]. */
    public function settle(string $id, ?string $idempotencyKey = null): array
    {
        return $this->client->request('POST', '/subaccounts/' . self::id($id) . '/settle', [], [], $idempotencyKey);
    }
}
