<?php

declare(strict_types=1);

namespace VoxoPay\Exception;

/**
 * No response was received: DNS, TLS, refused connection or a timeout.
 *
 * For a POST this means the outcome is unknown. Retry it only with the same
 * Idempotency-Key you sent the first time.
 */
class ConnectionException extends VoxoPayException
{
}
