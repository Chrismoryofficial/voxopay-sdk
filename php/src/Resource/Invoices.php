<?php

declare(strict_types=1);

namespace VoxoPay\Resource;

/** /v1/invoices. */
final class Invoices extends AbstractResource
{
    /**
     * POST /v1/invoices. Returns ['invoice' => [...]], created as DRAFT unless send=true.
     *
     * @param array<string,mixed> $params currency, customer{email,name,address}, items[{description,quantity,unitPrice}],
     *                                    taxPercent (18 = 18%), dueDate, notes, send
     */
    public function create(array $params, ?string $idempotencyKey = null): array
    {
        return $this->client->request('POST', '/invoices', [], $params, $idempotencyKey);
    }

    /** GET /v1/invoices/{id} — by id or invoice number. */
    public function retrieve(string $id): array
    {
        return $this->client->request('GET', '/invoices/' . self::id($id));
    }

    /** @param array<string,mixed> $params status, page, perPage */
    public function list(array $params = []): array
    {
        return $this->client->request('GET', '/invoices', $params);
    }

    /** POST /v1/invoices/{id}/send — emails it and moves it to SENT. */
    public function send(string $id): array
    {
        return $this->client->request('POST', '/invoices/' . self::id($id) . '/send', [], []);
    }
}
