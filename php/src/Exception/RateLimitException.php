<?php

declare(strict_types=1);

namespace VoxoPay\Exception;

/** 429: rate limited. */
class RateLimitException extends ApiException
{
    /** Seconds to wait, from error.details.retryAfter, when the API sent it. */
    public function getRetryAfter(): ?int
    {
        $value = $this->getDetails()['retryAfter'] ?? null;

        return is_numeric($value) ? (int) $value : null;
    }
}
