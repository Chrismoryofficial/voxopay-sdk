<?php

declare(strict_types=1);

namespace VoxoPay\Resource;

/** /v1/sms — sender IDs and bulk SMS. Live keys only. */
final class Sms extends AbstractResource
{
    /** GET /v1/sms/sender-ids/fee. Returns ['fee' => [...]]. */
    public function senderIdFee(): array
    {
        return $this->client->request('GET', '/sms/sender-ids/fee');
    }

    /** GET /v1/sms/sender-ids. Returns ['senderIds' => [...], 'fee' => [...]]. */
    public function senderIds(): array
    {
        return $this->client->request('GET', '/sms/sender-ids');
    }

    public function senderId(string $id): array
    {
        return $this->client->request('GET', '/sms/sender-ids/' . self::id($id));
    }

    /**
     * POST /v1/sms/sender-ids.
     *
     * @param array<string,mixed> $params senderId, justification, expectedFee
     */
    public function requestSenderId(array $params, ?string $idempotencyKey = null): array
    {
        return $this->client->request('POST', '/sms/sender-ids', [], $params, $idempotencyKey);
    }

    /** GET /v1/sms/credits. */
    public function credits(): array
    {
        return $this->client->request('GET', '/sms/credits');
    }

    /** POST /v1/sms/quote — how many parts (credits) a message body takes. */
    public function quote(string $body): array
    {
        return $this->client->request('POST', '/sms/quote', [], ['body' => $body]);
    }

    /**
     * POST /v1/sms/messages — one message to up to 1,000 numbers.
     *
     * @param list<string> $recipients
     */
    public function send(string $senderId, array $recipients, string $body, ?string $idempotencyKey = null): array
    {
        return $this->client->request('POST', '/sms/messages', [], [
            'senderId' => $senderId,
            'recipients' => $recipients,
            'body' => $body,
        ], $idempotencyKey);
    }
}
