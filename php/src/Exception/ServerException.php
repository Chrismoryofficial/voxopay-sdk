<?php

declare(strict_types=1);

namespace VoxoPay\Exception;

/** 5xx: a server-side failure. Safe to retry with the same Idempotency-Key. */
class ServerException extends ApiException
{
}
