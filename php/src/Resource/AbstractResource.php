<?php

declare(strict_types=1);

namespace VoxoPay\Resource;

use VoxoPay\Client;

abstract class AbstractResource
{
    public function __construct(protected readonly Client $client)
    {
    }

    protected static function id(string $id): string
    {
        if ($id === '') {
            throw new \InvalidArgumentException('An id is required.');
        }

        return rawurlencode($id);
    }
}
