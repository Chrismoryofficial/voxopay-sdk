<?php

declare(strict_types=1);

namespace VoxoPay\Http;

/** A raw HTTP response: status, lower-cased headers and the body. */
final class Response
{
    /** @param array<string,string> $headers keys are lower-cased */
    public function __construct(
        public readonly int $status,
        public readonly array $headers,
        public readonly string $body,
    ) {
    }

    public function header(string $name): ?string
    {
        return $this->headers[strtolower($name)] ?? null;
    }
}
