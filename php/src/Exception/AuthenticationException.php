<?php

declare(strict_types=1);

namespace VoxoPay\Exception;

/** 401: the key is missing, wrong, expired or revoked. */
class AuthenticationException extends ApiException
{
}
