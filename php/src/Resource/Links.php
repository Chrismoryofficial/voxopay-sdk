<?php

declare(strict_types=1);

namespace VoxoPay\Resource;

/** /v1/links — reusable payment links. */
final class Links extends AbstractResource
{
    /**
     * POST /v1/links. Returns ['link' => [...]].
     *
     * @param array<string,mixed> $params title, currency, amount, minAmount, description, slug,
     *                                    methods, singleUse, redirectUrl
     */
    public function create(array $params, ?string $idempotencyKey = null): array
    {
        return $this->client->request('POST', '/links', [], $params, $idempotencyKey);
    }

    /** GET /v1/links/{id} — by id or slug. */
    public function retrieve(string $id): array
    {
        return $this->client->request('GET', '/links/' . self::id($id));
    }

    /** @param array<string,mixed> $params page, perPage */
    public function list(array $params = []): array
    {
        return $this->client->request('GET', '/links', $params);
    }

    /** POST /v1/links/{id}/deactivate. */
    public function deactivate(string $id): array
    {
        return $this->client->request('POST', '/links/' . self::id($id) . '/deactivate', [], []);
    }
}
