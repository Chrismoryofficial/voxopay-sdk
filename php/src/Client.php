<?php

declare(strict_types=1);

namespace VoxoPay;

use VoxoPay\Exception\ApiException;
use VoxoPay\Exception\AuthenticationException;
use VoxoPay\Exception\ConflictException;
use VoxoPay\Exception\ConnectionException;
use VoxoPay\Exception\InvalidRequestException;
use VoxoPay\Exception\NotFoundException;
use VoxoPay\Exception\PermissionException;
use VoxoPay\Exception\RateLimitException;
use VoxoPay\Exception\ServerException;
use VoxoPay\Http\CurlTransport;
use VoxoPay\Http\Response;
use VoxoPay\Http\Transport;
use VoxoPay\Resource\Balances;
use VoxoPay\Resource\Bills;
use VoxoPay\Resource\Charges;
use VoxoPay\Resource\CheckoutSessions;
use VoxoPay\Resource\Customers;
use VoxoPay\Resource\Invoices;
use VoxoPay\Resource\Links;
use VoxoPay\Resource\Sms;
use VoxoPay\Resource\Subaccounts;
use VoxoPay\Resource\Transfers;

/**
 * A client for the VoxoPay public API (`{baseUrl}/v1`).
 *
 *     $voxo = new VoxoPay\Client(getenv('VOXOPAY_SECRET_KEY'), [
 *         'base_url' => 'https://voxopay.com',
 *     ]);
 *
 * Retries: only GET requests, and requests sent with an Idempotency-Key, are
 * ever retried automatically. A POST without a key is sent exactly once.
 */
final class Client
{
    public const VERSION = '0.1.0';

    /** Field names that hold money. A float here is always a bug. */
    private const AMOUNT_FIELDS = ['amount', 'minAmount', 'unitPrice', 'expectedFee'];

    public readonly Charges $charges;
    public readonly Transfers $transfers;
    public readonly Balances $balances;
    public readonly Subaccounts $subaccounts;
    public readonly CheckoutSessions $checkoutSessions;
    public readonly Links $links;
    public readonly Invoices $invoices;
    public readonly Customers $customers;
    public readonly Bills $bills;
    public readonly Sms $sms;

    private string $baseUrl;
    private float $timeout;
    private int $maxRetries;
    private Transport $transport;
    /** @var callable(float):void */
    private $sleep;

    /**
     * @param array{
     *     base_url?: string,
     *     timeout?: float,
     *     max_retries?: int,
     *     transport?: Transport,
     *     sleep?: callable(float):void,
     * } $options
     */
    public const DEFAULT_BASE_URL = 'https://voxopay.com';

    public function __construct(private readonly string $apiKey, array $options = [])
    {
        if (!str_starts_with($apiKey, 'sk_test_') && !str_starts_with($apiKey, 'sk_live_')) {
            throw new \InvalidArgumentException(
                'Use a secret key (sk_test_… or sk_live_…). Publishable pk_ keys are for browsers, not this SDK.'
            );
        }

        $baseUrl = trim((string) ($options['base_url'] ?? self::DEFAULT_BASE_URL));
        if ($baseUrl === '' || !preg_match('#^https?://#i', $baseUrl)) {
            throw new \InvalidArgumentException('base_url must be an http(s) address, for example ' . self::DEFAULT_BASE_URL . '.');
        }

        // Accept the address with or without a trailing /v1.
        $this->baseUrl = (string) preg_replace('#/v1/?$#', '', rtrim($baseUrl, '/'));
        $this->timeout = (float) ($options['timeout'] ?? 30.0);
        $this->maxRetries = max(0, (int) ($options['max_retries'] ?? 2));
        $this->transport = $options['transport'] ?? new CurlTransport();
        $this->sleep = $options['sleep'] ?? static function (float $seconds): void {
            usleep((int) round($seconds * 1_000_000));
        };

        $this->charges = new Charges($this);
        $this->transfers = new Transfers($this);
        $this->balances = new Balances($this);
        $this->subaccounts = new Subaccounts($this);
        $this->checkoutSessions = new CheckoutSessions($this);
        $this->links = new Links($this);
        $this->invoices = new Invoices($this);
        $this->customers = new Customers($this);
        $this->bills = new Bills($this);
        $this->sms = new Sms($this);
    }

    /** True for an sk_test_ key: nothing it does moves real money. */
    public function isTestMode(): bool
    {
        return str_starts_with($this->apiKey, 'sk_test_');
    }

    // ── reference data ───────────────────────────────────────────────────

    /** GET /v1/ping — confirms the key, and says which business and mode. */
    public function ping(): array
    {
        return $this->request('GET', '/ping');
    }

    /** GET /v1/methods — what can be charged right now, per currency. */
    public function paymentMethods(?string $country = null): array
    {
        return $this->request('GET', '/methods', $country === null ? [] : ['country' => $country]);
    }

    /** GET /v1/gateways — the ids a charge may name in "gateway". */
    public function gateways(): array
    {
        return $this->request('GET', '/gateways');
    }

    /** GET /v1/rates — stored exchange rates (units per 1 USD). */
    public function rates(): array
    {
        return $this->request('GET', '/rates');
    }

    /** POST /v1/convert — converts an amount at the platform's rates. Read-only. */
    public function convert(int|string $amount, string $from, string $to): array
    {
        return $this->request('POST', '/convert', [], ['amount' => $amount, 'from' => $from, 'to' => $to]);
    }

    /** GET /v1/events — the webhook event types and the signing scheme. */
    public function eventTypes(): array
    {
        return $this->request('GET', '/events');
    }

    // ── transport ────────────────────────────────────────────────────────

    /**
     * Send a request to /v1{path} and return the decoded JSON.
     *
     * @param array<string,mixed>      $query
     * @param array<string,mixed>|null $body
     *
     * @return array<string,mixed>
     */
    public function request(string $method, string $path, array $query = [], ?array $body = null, ?string $idempotencyKey = null): array
    {
        $method = strtoupper($method);

        if ($body !== null) {
            self::assertIntegerAmounts($body);
        }

        $url = $this->baseUrl . '/v1' . $path;
        $query = array_filter($query, static fn ($value) => $value !== null && $value !== '');
        if ($query !== []) {
            $url .= '?' . http_build_query($query, '', '&', PHP_QUERY_RFC3986);
        }

        $headers = [
            'Authorization' => 'Bearer ' . $this->apiKey,
            'Accept' => 'application/json',
            'User-Agent' => 'voxopay-php/' . self::VERSION . ' PHP/' . PHP_VERSION,
        ];

        $payload = null;
        if ($body !== null) {
            $headers['Content-Type'] = 'application/json';
            $payload = json_encode($body === [] ? new \stdClass() : $body, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        }

        if ($idempotencyKey !== null) {
            if ($idempotencyKey === '' || strlen($idempotencyKey) > 120) {
                throw new \InvalidArgumentException('An Idempotency-Key must be 1 to 120 characters.');
            }
            $headers['Idempotency-Key'] = $idempotencyKey;
        }

        // The rule that prevents duplicate charges: only a GET, or a write
        // the server can deduplicate by its Idempotency-Key, is retried.
        $retryable = $method === 'GET' || $idempotencyKey !== null;
        $attempt = 0;

        while (true) {
            try {
                $response = $this->transport->send($method, $url, $headers, $payload, $this->timeout);
            } catch (ConnectionException $e) {
                if ($retryable && $attempt < $this->maxRetries) {
                    ($this->sleep)($this->backoff($attempt, null));
                    $attempt++;
                    continue;
                }

                if ($method !== 'GET') {
                    throw new ConnectionException(
                        $e->getMessage() . ' The outcome of this ' . $method . ' is unknown; retry it only with the same Idempotency-Key.',
                        0,
                        $e
                    );
                }

                throw $e;
            }

            if ($response->status >= 200 && $response->status < 300) {
                return self::decode($response);
            }

            $error = self::toException($response);

            if ($retryable && $attempt < $this->maxRetries && self::shouldRetry($error)) {
                $retryAfter = $error instanceof RateLimitException ? $error->getRetryAfter() : null;
                ($this->sleep)($this->backoff($attempt, $retryAfter));
                $attempt++;
                continue;
            }

            throw $error;
        }
    }

    private function backoff(int $attempt, ?int $retryAfter): float
    {
        if ($retryAfter !== null && $retryAfter > 0) {
            return (float) min($retryAfter, 60);
        }

        $base = min(0.5 * (2 ** $attempt), 8.0);

        return $base / 2 + (mt_rand() / mt_getrandmax()) * ($base / 2);
    }

    private static function shouldRetry(ApiException $error): bool
    {
        return $error instanceof ServerException
            || $error instanceof RateLimitException
            || ($error instanceof ConflictException && $error->getErrorCode() === 'idempotency_in_progress');
    }

    /** @return array<string,mixed> */
    private static function decode(Response $response): array
    {
        if ($response->body === '') {
            return [];
        }

        $data = json_decode($response->body, true);

        if (!is_array($data)) {
            throw new ApiException('VoxoPay returned a response that is not JSON.', $response->status, 'invalid_response', [], null, $response->body);
        }

        return $data;
    }

    private static function toException(Response $response): ApiException
    {
        $data = json_decode($response->body, true);
        $error = is_array($data) && is_array($data['error'] ?? null) ? $data['error'] : [];

        $code = (string) ($error['code'] ?? 'http_' . $response->status);
        $message = (string) ($error['message'] ?? 'VoxoPay answered HTTP ' . $response->status . '.');
        $details = is_array($error['details'] ?? null) ? $error['details'] : [];
        $reference = isset($error['reference']) ? (string) $error['reference'] : null;
        $status = $response->status;

        $class = match (true) {
            $status === 400, $status === 422 => InvalidRequestException::class,
            $status === 401 => AuthenticationException::class,
            $status === 403 => PermissionException::class,
            $status === 404 => NotFoundException::class,
            $status === 409 => ConflictException::class,
            $status === 429 => RateLimitException::class,
            $status >= 500 => ServerException::class,
            default => ApiException::class,
        };

        return new $class($message, $status, $code, $details, $reference, $response->body);
    }

    /** @param array<mixed> $data */
    private static function assertIntegerAmounts(array $data, string $path = ''): void
    {
        foreach ($data as $key => $value) {
            $here = $path === '' ? (string) $key : $path . '.' . $key;

            if (is_array($value)) {
                self::assertIntegerAmounts($value, $here);
            } elseif (is_float($value) && in_array((string) $key, self::AMOUNT_FIELDS, true)) {
                throw new \InvalidArgumentException(
                    $here . ' must be a string such as "12.50" (or an integer in the smallest unit), not a float.'
                );
            } elseif (is_string($value) && in_array((string) $key, self::AMOUNT_FIELDS, true) && preg_match('/^\d+(\.\d{1,8})?$/', $value) !== 1) {
                throw new \InvalidArgumentException($here . ' must be written like "12.50" or "250000", not "' . $value . '".');
            }
        }
    }
}
