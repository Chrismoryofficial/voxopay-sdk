<?php

declare(strict_types=1);

namespace VoxoPay\Resource;

/** /v1/customers. */
final class Customers extends AbstractResource
{
    /**
     * POST /v1/customers. Returns ['customer' => [...]].
     *
     * @param array<string,mixed> $params email (required), name, phone, metadata
     */
    public function create(array $params, ?string $idempotencyKey = null): array
    {
        return $this->client->request('POST', '/customers', [], $params, $idempotencyKey);
    }

    public function retrieve(string $id): array
    {
        return $this->client->request('GET', '/customers/' . self::id($id));
    }

    /** @param array<string,mixed> $params email, page, perPage */
    public function list(array $params = []): array
    {
        return $this->client->request('GET', '/customers', $params);
    }
}
