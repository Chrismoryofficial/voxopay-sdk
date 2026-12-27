<?php

declare(strict_types=1);

namespace VoxoPay\Exception;

/** 409: for example an Idempotency-Key reused with a different body. */
class ConflictException extends ApiException
{
}
