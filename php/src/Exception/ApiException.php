<?php

declare(strict_types=1);

namespace VoxoPay\Exception;

/**
 * The API answered with an error:
 * { "error": { "code": "...", "message": "...", "details": {...}, "reference": "..." } }
 *
 * Branch on getErrorCode(), never on the message.
 */
class ApiException extends VoxoPayException
{
    /** @param array<string,mixed> $details */
    public function __construct(
        string $message,
        private readonly int $httpStatus,
        private readonly string $errorCode,
        private readonly array $details = [],
        private readonly ?string $reference = null,
        private readonly ?string $rawBody = null,
    ) {
        parent::__construct($message, $httpStatus);
    }

    public function getHttpStatus(): int
    {
        return $this->httpStatus;
    }

    /** The stable machine-readable code, such as "country_mismatch". */
    public function getErrorCode(): string
    {
        return $this->errorCode;
    }

    /** @return array<string,mixed> */
    public function getDetails(): array
    {
        return $this->details;
    }

    /** Server errors carry a short reference to quote to support. */
    public function getReference(): ?string
    {
        return $this->reference;
    }

    public function getRawBody(): ?string
    {
        return $this->rawBody;
    }
}
