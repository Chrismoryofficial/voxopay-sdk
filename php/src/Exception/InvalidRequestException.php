<?php

declare(strict_types=1);

namespace VoxoPay\Exception;

/** 400 or 422: the request was malformed or failed validation. See getDetails()['fields']. */
class InvalidRequestException extends ApiException
{
}
