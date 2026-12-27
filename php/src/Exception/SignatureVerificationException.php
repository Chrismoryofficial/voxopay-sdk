<?php

declare(strict_types=1);

namespace VoxoPay\Exception;

/** A webhook's X-Voxo-Signature header did not verify. Respond 400. */
class SignatureVerificationException extends VoxoPayException
{
}
