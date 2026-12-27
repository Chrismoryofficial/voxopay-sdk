<?php

declare(strict_types=1);

namespace VoxoPay\Exception;

/** 403: the key is valid but not allowed to do this (scope, IP allowlist, live access). */
class PermissionException extends ApiException
{
}
