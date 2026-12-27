<?php

declare(strict_types=1);

/*
 * Offline test suite for the PHP SDK. No network, no dependencies:
 *
 *     php tests/run.php
 *
 * Every HTTP call goes to FakeTransport below.
 */

spl_autoload_register(static function (string $class): void {
    $prefix = 'VoxoPay\\';
    if (str_starts_with($class, $prefix)) {
        $file = __DIR__ . '/../src/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
        if (is_file($file)) {
            require $file;
        }
    }
});

use VoxoPay\Client;
use VoxoPay\Exception\ConnectionException;
use VoxoPay\Exception\ConflictException;
use VoxoPay\Exception\InvalidRequestException;
use VoxoPay\Exception\NotFoundException;
use VoxoPay\Exception\PermissionException;
use VoxoPay\Exception\RateLimitException;
use VoxoPay\Exception\ServerException;
use VoxoPay\Exception\SignatureVerificationException;
use VoxoPay\Http\Response;
use VoxoPay\Http\Transport;
use VoxoPay\Webhook;

final class FakeTransport implements Transport
{
    /** @var list<array{method:string,url:string,headers:array<string,string>,body:?string}> */
    public array $requests = [];

    /** @param list<Response|\Throwable> $queue */
    public function __construct(public array $queue)
    {
    }

    public function send(string $method, string $url, array $headers, ?string $body, float $timeout): Response
    {
        $this->requests[] = compact('method', 'url', 'headers', 'body');
        $next = array_shift($this->queue);
        if ($next === null) {
            throw new RuntimeException('FakeTransport: no response queued');
        }
        if ($next instanceof Throwable) {
            throw $next;
        }

        return $next;
    }
}

function json(int $status, array $body): Response
{
    return new Response($status, ['content-type' => 'application/json'], (string) json_encode($body));
}

function client(FakeTransport $transport, int $retries = 2): Client
{
    return new Client('sk_test_xxx', [
        'base_url' => 'https://voxopay.test/',
        'transport' => $transport,
        'max_retries' => $retries,
        'sleep' => static function (float $s): void {
        },
    ]);
}

$tests = [];
$test = static function (string $name, callable $fn) use (&$tests): void {
    $tests[$name] = $fn;
};

function check(bool $condition, string $message = 'assertion failed'): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

function expectThrows(string $class, callable $fn): Throwable
{
    try {
        $fn();
    } catch (Throwable $e) {
        check($e instanceof $class, 'expected ' . $class . ', got ' . $e::class . ': ' . $e->getMessage());

        return $e;
    }
    throw new RuntimeException('expected ' . $class . ' to be thrown');
}

// ── client ───────────────────────────────────────────────────────────────

$test('rejects publishable and malformed keys', static function (): void {
    expectThrows(InvalidArgumentException::class, static fn () => new Client('pk_test_xxx', ['base_url' => 'https://voxopay.test']));
    expectThrows(InvalidArgumentException::class, static fn () => new Client('sk_test_xxx', ['base_url' => '']));
    $default = new ReflectionProperty(Client::class, 'baseUrl');
    $default->setAccessible(true);
    check($default->getValue(new Client('sk_test_xxx')) === 'https://voxopay.com', 'defaults to https://voxopay.com');
});

$test('creates a charge with auth, JSON body and idempotency key', static function (): void {
    $t = new FakeTransport([json(201, ['charge' => ['id' => 'ch_1', 'status' => 'PENDING']])]);
    $res = client($t)->charges->create([
        'amount' => 250000,
        'currency' => 'TZS',
        'method' => 'MOBILE_MONEY',
        'customer' => ['phone' => '255700000000'],
    ], 'order-1');

    check($res['charge']['status'] === 'PENDING');
    $r = $t->requests[0];
    check($r['method'] === 'POST');
    check($r['url'] === 'https://voxopay.test/v1/charges', $r['url']);
    check($r['headers']['Authorization'] === 'Bearer sk_test_xxx');
    check($r['headers']['Idempotency-Key'] === 'order-1');
    check($r['headers']['Content-Type'] === 'application/json');
    check(json_decode((string) $r['body'], true)['amount'] === 250000);
});

$test('accepts a base URL that already ends in /v1', static function (): void {
    $t = new FakeTransport([json(200, ['ok' => true])]);
    (new Client('sk_test_xxx', ['base_url' => 'https://voxopay.test/v1', 'transport' => $t]))->ping();
    check($t->requests[0]['url'] === 'https://voxopay.test/v1/ping', $t->requests[0]['url']);
});

$test('sends an amount written as a string unchanged', static function (): void {
    $t = new FakeTransport([json(201, ['charge' => ['id' => 'ch_1']])]);
    client($t)->charges->create(['amount' => '12.50', 'currency' => 'USD', 'method' => 'CARD'], 'order-12');
    check(json_decode((string) $t->requests[0]['body'], true)['amount'] === '12.50');
});

$test('refuses a badly written amount string before sending', static function (): void {
    $t = new FakeTransport([]);
    expectThrows(InvalidArgumentException::class, static fn () => client($t)->charges->create([
        'amount' => '12,50', 'currency' => 'USD', 'method' => 'CARD',
    ]));
    check($t->requests === []);
});

$test('refuses a float amount before sending', static function (): void {
    $t = new FakeTransport([]);
    expectThrows(InvalidArgumentException::class, static fn () => client($t)->charges->create([
        'amount' => 12.5, 'currency' => 'USD', 'method' => 'CARD',
    ]));
    check($t->requests === []);
});

$test('never retries a charge without an idempotency key', static function (): void {
    $t = new FakeTransport([json(503, ['error' => ['code' => 'service_unavailable', 'message' => 'down']])]);
    expectThrows(ServerException::class, static fn () => client($t)->charges->create([
        'amount' => 1000, 'currency' => 'USD', 'method' => 'CARD',
    ]));
    check(count($t->requests) === 1, 'sent ' . count($t->requests) . ' times');
});

$test('never retries a charge without a key on a network error', static function (): void {
    $t = new FakeTransport([new ConnectionException('timeout'), json(201, ['charge' => []])]);
    $e = expectThrows(ConnectionException::class, static fn () => client($t)->charges->create([
        'amount' => 1000, 'currency' => 'USD', 'method' => 'CARD',
    ]));
    check(count($t->requests) === 1);
    check(str_contains($e->getMessage(), 'Idempotency-Key'));
});

$test('retries a charge with an idempotency key, reusing the same key', static function (): void {
    $t = new FakeTransport([
        new ConnectionException('timeout'),
        json(500, ['error' => ['code' => 'server_error', 'message' => 'x', 'reference' => 'e_1']]),
        json(201, ['charge' => ['id' => 'ch_1']]),
    ]);
    $res = client($t)->charges->create(['amount' => 1000, 'currency' => 'USD', 'method' => 'CARD'], 'order-9');
    check($res['charge']['id'] === 'ch_1');
    check(count($t->requests) === 3);
    foreach ($t->requests as $r) {
        check($r['headers']['Idempotency-Key'] === 'order-9');
        check($r['body'] === $t->requests[0]['body']);
    }
});

$test('retries GET on 5xx and 429, up to max_retries', static function (): void {
    $t = new FakeTransport([
        json(429, ['error' => ['code' => 'rate_limited', 'message' => 'slow', 'details' => ['retryAfter' => 2]]]),
        json(502, ['error' => ['code' => 'bad_gateway', 'message' => 'x']]),
        json(200, ['charge' => ['id' => 'ch_1']]),
    ]);
    $slept = [];
    $c = new Client('sk_test_xxx', [
        'base_url' => 'https://voxopay.test',
        'transport' => $t,
        'sleep' => static function (float $s) use (&$slept): void {
            $slept[] = $s;
        },
    ]);
    check($c->charges->retrieve('ch_1')['charge']['id'] === 'ch_1');
    check(count($t->requests) === 3);
    check($slept[0] === 2.0, 'honours details.retryAfter');

    $t2 = new FakeTransport(array_fill(0, 5, json(503, ['error' => ['code' => 'x', 'message' => 'x']])));
    expectThrows(ServerException::class, static fn () => client($t2, 2)->balances->list());
    check(count($t2->requests) === 3);
});

$test('does not retry 4xx errors', static function (): void {
    $t = new FakeTransport([json(422, ['error' => ['code' => 'country_mismatch', 'message' => 'm', 'details' => ['country' => 'TZ']]])]);
    $e = expectThrows(InvalidRequestException::class, static fn () => client($t)->charges->create(
        ['amount' => 1000, 'currency' => 'TZS', 'method' => 'MOBILE_MONEY', 'customer' => ['phone' => '254700000000'], 'country' => 'TZ'],
        'order-2'
    ));
    check($e->getErrorCode() === 'country_mismatch');
    check($e->getHttpStatus() === 422);
    check($e->getDetails() === ['country' => 'TZ']);
    check(count($t->requests) === 1);
});

$test('maps status codes to exception classes', static function (): void {
    $t = new FakeTransport([
        json(403, ['error' => ['code' => 'scope_missing', 'message' => 'm']]),
        json(404, ['error' => ['code' => 'not_found', 'message' => 'm']]),
        json(409, ['error' => ['code' => 'idempotency_key_reused', 'message' => 'm']]),
        json(429, ['error' => ['code' => 'rate_limited', 'message' => 'm', 'details' => ['retryAfter' => 7]]]),
    ]);
    $c = client($t, 0);
    expectThrows(PermissionException::class, static fn () => $c->transfers->list());
    expectThrows(NotFoundException::class, static fn () => $c->charges->retrieve('nope'));
    expectThrows(ConflictException::class, static fn () => $c->charges->refund('ch_1', [], 'k'));
    $e = expectThrows(RateLimitException::class, static fn () => $c->customers->list());
    check($e->getRetryAfter() === 7);
});

$test('builds query strings and encodes ids', static function (): void {
    $t = new FakeTransport([json(200, ['data' => [], 'meta' => []]), json(200, ['charge' => []])]);
    $c = client($t);
    $c->charges->list(['status' => 'SUCCEEDED', 'perPage' => 50, 'customerId' => null]);
    check($t->requests[0]['url'] === 'https://voxopay.test/v1/charges?status=SUCCEEDED&perPage=50', $t->requests[0]['url']);
    $c->charges->retrieve('order 1/2');
    check($t->requests[1]['url'] === 'https://voxopay.test/v1/charges/order%201%2F2', $t->requests[1]['url']);
});

$test('covers the remaining endpoints with the right method and path', static function (): void {
    $calls = [
        ['GET', '/v1/methods?country=KE', static fn (Client $c) => $c->paymentMethods('KE')],
        ['GET', '/v1/gateways', static fn (Client $c) => $c->gateways()],
        ['GET', '/v1/rates', static fn (Client $c) => $c->rates()],
        ['POST', '/v1/convert', static fn (Client $c) => $c->convert(1000, 'USD', 'TZS')],
        ['GET', '/v1/events', static fn (Client $c) => $c->eventTypes()],
        ['POST', '/v1/charges/ch_1/sync', static fn (Client $c) => $c->charges->sync('ch_1')],
        ['GET', '/v1/charges/ch_1/refunds', static fn (Client $c) => $c->charges->listRefunds('ch_1')],
        ['POST', '/v1/transfers', static fn (Client $c) => $c->transfers->create(['amount' => 1, 'currency' => 'TZS', 'method' => 'MOBILE_MONEY', 'destination' => []], 'w-1')],
        ['POST', '/v1/transfers/quote', static fn (Client $c) => $c->transfers->quote(['amount' => 1, 'currency' => 'TZS', 'method' => 'MOBILE_MONEY'])],
        ['GET', '/v1/transfers/tr_1', static fn (Client $c) => $c->transfers->retrieve('tr_1')],
        ['GET', '/v1/ledger?currency=TZS', static fn (Client $c) => $c->balances->ledger(['currency' => 'TZS'])],
        ['POST', '/v1/subaccounts/sub_1/settle', static fn (Client $c) => $c->subaccounts->settle('sub_1')],
        ['POST', '/v1/checkout-sessions', static fn (Client $c) => $c->checkoutSessions->create(['amount' => 4999, 'currency' => 'USD'])],
        ['GET', '/v1/checkout-sessions/cs_1', static fn (Client $c) => $c->checkoutSessions->retrieve('cs_1')],
        ['POST', '/v1/links/l_1/deactivate', static fn (Client $c) => $c->links->deactivate('l_1')],
        ['POST', '/v1/invoices/in_1/send', static fn (Client $c) => $c->invoices->send('in_1')],
        ['GET', '/v1/customers/cus_1', static fn (Client $c) => $c->customers->retrieve('cus_1')],
        ['GET', '/v1/bills/billers?category=electricity', static fn (Client $c) => $c->bills->billers(['category' => 'electricity'])],
        ['POST', '/v1/bills/payments', static fn (Client $c) => $c->bills->pay(['billerId' => 'b', 'amount' => 20000, 'details' => []], 'bill-1')],
        ['POST', '/v1/sms/messages', static fn (Client $c) => $c->sms->send('SHOP', ['255700000000'], 'Hi')],
        ['GET', '/v1/sms/credits', static fn (Client $c) => $c->sms->credits()],
    ];
    foreach ($calls as [$method, $path, $call]) {
        $t = new FakeTransport([json(200, [])]);
        $call(client($t));
        check($t->requests[0]['method'] === $method, $path . ' method ' . $t->requests[0]['method']);
        check($t->requests[0]['url'] === 'https://voxopay.test' . $path, $t->requests[0]['url']);
    }
});

// ── webhooks ─────────────────────────────────────────────────────────────

$secret = 'whsec_test_secret';
$body = '{"id":"evt_1","type":"charge.succeeded","mode":"TEST","createdAt":"2026-01-01T00:00:00Z","data":{"charge":{"id":"ch_1","status":"SUCCEEDED"}}}';

$test('verifies a valid signature and returns the event', static function () use ($secret, $body): void {
    $now = 1767225600;
    $header = 't=' . $now . ',v1=' . hash_hmac('sha256', $now . '.' . $body, $secret);
    $event = Webhook::constructEvent($body, $header, $secret, 300, $now + 10);
    check($event['type'] === 'charge.succeeded');
    check($event['data']['charge']['id'] === 'ch_1');
});

$test('rejects a tampered body, wrong secret, bad header and old timestamp', static function () use ($secret, $body): void {
    $now = 1767225600;
    $header = Webhook::generateTestHeader($body, $secret, $now);
    expectThrows(SignatureVerificationException::class, static fn () => Webhook::verify($body . ' ', $header, $secret, 300, $now));
    expectThrows(SignatureVerificationException::class, static fn () => Webhook::verify($body, $header, 'whsec_other', 300, $now));
    expectThrows(SignatureVerificationException::class, static fn () => Webhook::verify($body, 'garbage', $secret, 300, $now));
    expectThrows(SignatureVerificationException::class, static fn () => Webhook::verify($body, null, $secret, 300, $now));
    expectThrows(SignatureVerificationException::class, static fn () => Webhook::verify($body, $header, $secret, 300, $now + 301));
});

$test('accepts any of several secrets', static function () use ($body): void {
    $now = 1767225600;
    $header = Webhook::generateTestHeader($body, 'whsec_new', $now);
    Webhook::verify($body, $header, ['whsec_old', 'whsec_new'], 300, $now);
    check(true);
});

// ── run ──────────────────────────────────────────────────────────────────

$failed = 0;
foreach ($tests as $name => $fn) {
    try {
        $fn();
        echo "  ok   {$name}\n";
    } catch (Throwable $e) {
        $failed++;
        echo "  FAIL {$name}\n       " . $e::class . ': ' . $e->getMessage() . "\n";
    }
}

$total = count($tests);
echo "\n" . ($total - $failed) . " passed, {$failed} failed, {$total} total\n";
exit($failed === 0 ? 0 : 1);
