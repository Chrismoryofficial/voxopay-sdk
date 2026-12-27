<?php

declare(strict_types=1);

namespace VoxoPay;

use VoxoPay\Exception\SignatureVerificationException;

/**
 * Verifies VoxoPay webhook deliveries.
 *
 * Every delivery carries
 *
 *     X-Voxo-Signature: t=<unix seconds>,v1=<hex HMAC-SHA256 of "<t>.<raw body>">
 *
 * signed with your endpoint's signing secret (or, for a charge created with a
 * callbackUrl, your callback signing secret). Always pass the raw request body
 * exactly as received; re-encoded JSON will not verify.
 */
final class Webhook
{
    public const SIGNATURE_HEADER = 'X-Voxo-Signature';
    public const EVENT_ID_HEADER = 'X-Voxo-Event-Id';
    public const DEFAULT_TOLERANCE = 300;

    /**
     * Verify the signature and return the decoded event:
     * ['id' => ..., 'type' => 'charge.succeeded', 'mode' => 'LIVE', 'createdAt' => ..., 'data' => [...]].
     *
     * @param string|list<string> $secrets one secret, or several (for example during rotation)
     *
     * @throws SignatureVerificationException
     */
    public static function constructEvent(
        string $rawBody,
        ?string $signatureHeader,
        string|array $secrets,
        int $tolerance = self::DEFAULT_TOLERANCE,
        ?int $now = null,
    ): array {
        self::verify($rawBody, $signatureHeader, $secrets, $tolerance, $now);

        $event = json_decode($rawBody, true);

        if (!is_array($event)) {
            throw new SignatureVerificationException('The webhook body is not a JSON object.');
        }

        return $event;
    }

    /**
     * @param string|list<string> $secrets
     *
     * @throws SignatureVerificationException
     */
    public static function verify(
        string $rawBody,
        ?string $signatureHeader,
        string|array $secrets,
        int $tolerance = self::DEFAULT_TOLERANCE,
        ?int $now = null,
    ): void {
        if ($signatureHeader === null || trim($signatureHeader) === '') {
            throw new SignatureVerificationException('The ' . self::SIGNATURE_HEADER . ' header is missing.');
        }

        $timestamp = null;
        $signatures = [];

        foreach (explode(',', $signatureHeader) as $part) {
            $pair = explode('=', trim($part), 2);
            if (count($pair) !== 2) {
                continue;
            }
            if ($pair[0] === 't' && ctype_digit($pair[1])) {
                $timestamp = (int) $pair[1];
            } elseif ($pair[0] === 'v1' && $pair[1] !== '') {
                $signatures[] = strtolower($pair[1]);
            }
        }

        if ($timestamp === null || $signatures === []) {
            throw new SignatureVerificationException('The ' . self::SIGNATURE_HEADER . ' header is malformed.');
        }

        $secrets = array_values(array_filter((array) $secrets, static fn ($s) => is_string($s) && $s !== ''));
        if ($secrets === []) {
            throw new SignatureVerificationException('No webhook signing secret was configured.');
        }

        $matched = false;
        foreach ($secrets as $secret) {
            $expected = self::computeSignature($timestamp, $rawBody, $secret);
            foreach ($signatures as $signature) {
                // Constant-time: never compare signatures with == or ===.
                if (hash_equals($expected, $signature)) {
                    $matched = true;
                }
            }
        }

        if (!$matched) {
            throw new SignatureVerificationException('The webhook signature does not match.');
        }

        if ($tolerance > 0 && abs(($now ?? time()) - $timestamp) > $tolerance) {
            throw new SignatureVerificationException('The webhook timestamp is outside the allowed window.');
        }
    }

    /** The hex HMAC-SHA256 of "<timestamp>.<raw body>". */
    public static function computeSignature(int $timestamp, string $rawBody, string $secret): string
    {
        return hash_hmac('sha256', $timestamp . '.' . $rawBody, $secret);
    }

    /** Build a header value, for testing your own handler. */
    public static function generateTestHeader(string $rawBody, string $secret, ?int $timestamp = null): string
    {
        $timestamp ??= time();

        return 't=' . $timestamp . ',v1=' . self::computeSignature($timestamp, $rawBody, $secret);
    }
}
