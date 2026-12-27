<?php

declare(strict_types=1);

namespace VoxoPay\Http;

/**
 * Sends one HTTP request. Swap in your own (or a fake in tests) through the
 * client's "transport" option.
 */
interface Transport
{
    /**
     * @param array<string,string> $headers
     *
     * @throws \VoxoPay\Exception\ConnectionException when no response was received
     */
    public function send(string $method, string $url, array $headers, ?string $body, float $timeout): Response;
}
