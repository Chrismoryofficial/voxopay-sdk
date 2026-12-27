import { test } from 'node:test';
import assert from 'node:assert/strict';
import {
  ConflictError,
  InvalidRequestError,
  NotFoundError,
  PermissionError,
  RateLimitError,
  ServerError,
  VoxoPay,
  VoxoPayConnectionError,
} from '../src/index.ts';
import type { FetchLike } from '../src/index.ts';

interface Sent {
  url: string;
  method: string;
  headers: Record<string, string>;
  body: string | undefined;
}

type Queued = { status: number; body: unknown } | Error;

function fakeFetch(queue: Queued[]): { fetch: FetchLike; sent: Sent[] } {
  const sent: Sent[] = [];
  const fetch: FetchLike = async (url, init) => {
    sent.push({ url, method: init.method, headers: init.headers, body: init.body });
    const next = queue.shift();
    if (next === undefined) throw new Error('fakeFetch: nothing queued');
    if (next instanceof Error) throw next;
    const text = typeof next.body === 'string' ? next.body : JSON.stringify(next.body);
    return { status: next.status, text: async () => text, headers: { get: () => null } };
  };
  return { fetch, sent };
}

function client(queue: Queued[], maxRetries = 2) {
  const { fetch, sent } = fakeFetch(queue);
  const slept: number[] = [];
  const voxo = new VoxoPay('sk_test_xxx', {
    baseUrl: 'https://voxopay.test/',
    fetch,
    maxRetries,
    sleep: async (ms) => {
      slept.push(ms);
    },
  });
  return { voxo, sent, slept };
}

const err = (status: number, code: string, details?: Record<string, unknown>) => ({
  status,
  body: { error: { code, message: code, ...(details ? { details } : {}) } },
});

test('rejects publishable keys and a missing base URL', () => {
  assert.throws(() => new VoxoPay('pk_test_xxx', { baseUrl: 'https://voxopay.test' }), TypeError);
  assert.throws(() => new VoxoPay('sk_test_xxx', { baseUrl: '' }), TypeError);
  assert.equal(new VoxoPay('sk_test_xxx', { fetch: async () => { throw new Error('no network in tests'); } }).baseUrl, 'https://voxopay.com');
});

test('creates a charge with auth, JSON body and idempotency key', async () => {
  const { voxo, sent } = client([{ status: 201, body: { charge: { id: 'ch_1', status: 'PENDING' } } }]);
  const res = await voxo.charges.create(
    { amount: 250000, currency: 'TZS', method: 'MOBILE_MONEY', customer: { phone: '255700000000' } },
    { idempotencyKey: 'order-1' },
  );
  assert.equal(res.charge.status, 'PENDING');
  const [req] = sent;
  assert.ok(req);
  assert.equal(req.method, 'POST');
  assert.equal(req.url, 'https://voxopay.test/v1/charges');
  assert.equal(req.headers['Authorization'], 'Bearer sk_test_xxx');
  assert.equal(req.headers['Idempotency-Key'], 'order-1');
  assert.equal(req.headers['Content-Type'], 'application/json');
  assert.equal(JSON.parse(req.body ?? '{}').amount, 250000);
});

test('accepts a base URL that already ends in /v1', async () => {
  const { fetch, sent } = fakeFetch([{ status: 200, body: { ok: true } }]);
  await new VoxoPay('sk_test_xxx', { baseUrl: 'https://voxopay.test/v1', fetch }).ping();
  assert.equal(sent[0]?.url, 'https://voxopay.test/v1/ping');
});

test('sends an amount written as a string unchanged', async () => {
  const { voxo, sent } = client([{ status: 201, body: { charge: { id: 'ch_1' } } }]);
  await voxo.charges.create({ amount: '12.50', currency: 'USD', method: 'CARD' }, { idempotencyKey: 'order-12' });
  assert.equal(JSON.parse(sent[0]?.body ?? '{}').amount, '12.50');
});

test('refuses a badly written amount string before sending', async () => {
  const { voxo, sent } = client([]);
  await assert.rejects(voxo.charges.create({ amount: '12,50', currency: 'USD', method: 'CARD' }), TypeError);
  assert.equal(sent.length, 0);
});

test('refuses a non-integer amount before sending', async () => {
  const { voxo, sent } = client([]);
  await assert.rejects(voxo.charges.create({ amount: 12.5, currency: 'USD', method: 'CARD' }), TypeError);
  assert.equal(sent.length, 0);
});

test('never retries a charge without an idempotency key (5xx)', async () => {
  const { voxo, sent } = client([err(503, 'service_unavailable'), { status: 201, body: {} }]);
  await assert.rejects(voxo.charges.create({ amount: 1000, currency: 'USD', method: 'CARD' }), ServerError);
  assert.equal(sent.length, 1);
});

test('never retries a charge without an idempotency key (network error)', async () => {
  const { voxo, sent } = client([new Error('socket hang up'), { status: 201, body: {} }]);
  await assert.rejects(voxo.charges.create({ amount: 1000, currency: 'USD', method: 'CARD' }), (e: unknown) => {
    assert.ok(e instanceof VoxoPayConnectionError);
    assert.match(e.message, /idempotency key/);
    return true;
  });
  assert.equal(sent.length, 1);
});

test('retries a keyed charge with the same key and body', async () => {
  const { voxo, sent } = client([
    new Error('timeout'),
    err(500, 'server_error'),
    { status: 201, body: { charge: { id: 'ch_1' } } },
  ]);
  const res = await voxo.charges.create({ amount: 1000, currency: 'USD', method: 'CARD' }, { idempotencyKey: 'order-9' });
  assert.equal(res.charge.id, 'ch_1');
  assert.equal(sent.length, 3);
  for (const req of sent) {
    assert.equal(req.headers['Idempotency-Key'], 'order-9');
    assert.equal(req.body, sent[0]?.body);
  }
});

test('retries GET on 429 (honouring retryAfter) and 5xx, up to maxRetries', async () => {
  const { voxo, sent, slept } = client([
    err(429, 'rate_limited', { retryAfter: 2 }),
    err(502, 'bad_gateway'),
    { status: 200, body: { charge: { id: 'ch_1' } } },
  ]);
  const res = await voxo.charges.retrieve('ch_1');
  assert.equal(res.charge.id, 'ch_1');
  assert.equal(sent.length, 3);
  assert.equal(slept[0], 2000);

  const second = client(Array.from({ length: 5 }, () => err(503, 'x')), 2);
  await assert.rejects(second.voxo.balances.list(), ServerError);
  assert.equal(second.sent.length, 3);
});

test('does not retry 4xx and exposes code, status and details', async () => {
  const { voxo, sent } = client([err(422, 'country_mismatch', { country: 'TZ' })]);
  await assert.rejects(
    voxo.charges.create(
      { amount: 1000, currency: 'TZS', method: 'MOBILE_MONEY', customer: { phone: '254700000000' }, country: 'TZ' },
      { idempotencyKey: 'order-2' },
    ),
    (e: unknown) => {
      assert.ok(e instanceof InvalidRequestError);
      assert.equal(e.code, 'country_mismatch');
      assert.equal(e.status, 422);
      assert.deepEqual(e.details, { country: 'TZ' });
      return true;
    },
  );
  assert.equal(sent.length, 1);
});

test('maps status codes to error classes', async () => {
  const { voxo } = client(
    [err(403, 'scope_missing'), err(404, 'not_found'), err(409, 'idempotency_key_reused'), err(429, 'rate_limited', { retryAfter: 7 })],
    0,
  );
  await assert.rejects(voxo.transfers.list(), PermissionError);
  await assert.rejects(voxo.charges.retrieve('nope'), NotFoundError);
  await assert.rejects(voxo.charges.refund('ch_1', {}, { idempotencyKey: 'k' }), ConflictError);
  await assert.rejects(voxo.customers.list(), (e: unknown) => e instanceof RateLimitError && e.retryAfter === 7);
});

test('builds query strings and encodes ids', async () => {
  const { voxo, sent } = client([
    { status: 200, body: { data: [], meta: {} } },
    { status: 200, body: { charge: {} } },
  ]);
  await voxo.charges.list({ status: 'SUCCEEDED', perPage: 50 });
  assert.equal(sent[0]?.url, 'https://voxopay.test/v1/charges?status=SUCCEEDED&perPage=50');
  await voxo.charges.retrieve('order 1/2');
  assert.equal(sent[1]?.url, 'https://voxopay.test/v1/charges/order%201%2F2');
});

test('bills.pay requires an idempotency key', async () => {
  const { voxo } = client([]);
  await assert.rejects(
    async () => voxo.bills.pay({ billerId: 'b', amount: 1000, details: {} }, { idempotencyKey: '' }),
    TypeError,
  );
});

test('covers the remaining endpoints with the right method and path', async () => {
  const cases: Array<[string, string, (v: VoxoPay) => Promise<unknown>]> = [
    ['GET', '/v1/methods?country=KE', (v) => v.paymentMethods('KE')],
    ['GET', '/v1/gateways', (v) => v.gateways()],
    ['GET', '/v1/rates', (v) => v.rates()],
    ['POST', '/v1/convert', (v) => v.convert(1000, 'USD', 'TZS')],
    ['GET', '/v1/events', (v) => v.eventTypes()],
    ['POST', '/v1/charges/ch_1/sync', (v) => v.charges.sync('ch_1')],
    ['GET', '/v1/charges/ch_1/refunds', (v) => v.charges.listRefunds('ch_1')],
    ['POST', '/v1/transfers', (v) => v.transfers.create({ amount: 1, currency: 'TZS', method: 'MOBILE_MONEY', destination: {} }, { idempotencyKey: 'w-1' })],
    ['POST', '/v1/transfers/quote', (v) => v.transfers.quote({ amount: 1, currency: 'TZS', method: 'MOBILE_MONEY' })],
    ['GET', '/v1/transfers/tr_1', (v) => v.transfers.retrieve('tr_1')],
    ['GET', '/v1/ledger?currency=TZS', (v) => v.balances.ledger({ currency: 'TZS' })],
    ['POST', '/v1/subaccounts/sub_1/settle', (v) => v.subaccounts.settle('sub_1')],
    ['POST', '/v1/checkout-sessions', (v) => v.checkoutSessions.create({ amount: 4999, currency: 'USD' })],
    ['GET', '/v1/checkout-sessions/cs_1', (v) => v.checkoutSessions.retrieve('cs_1')],
    ['POST', '/v1/links/l_1/deactivate', (v) => v.links.deactivate('l_1')],
    ['POST', '/v1/invoices/in_1/send', (v) => v.invoices.send('in_1')],
    ['GET', '/v1/customers/cus_1', (v) => v.customers.retrieve('cus_1')],
    ['GET', '/v1/bills/billers?category=electricity', (v) => v.bills.billers({ category: 'electricity' })],
    ['POST', '/v1/bills/payments', (v) => v.bills.pay({ billerId: 'b', amount: 20000, details: {} }, { idempotencyKey: 'bill-1' })],
    ['POST', '/v1/sms/messages', (v) => v.sms.send({ senderId: 'SHOP', recipients: ['255700000000'], body: 'Hi' })],
    ['GET', '/v1/sms/credits', (v) => v.sms.credits()],
  ];
  for (const [method, path, call] of cases) {
    const { voxo, sent } = client([{ status: 200, body: {} }]);
    await call(voxo);
    assert.equal(sent[0]?.method, method, path);
    assert.equal(sent[0]?.url, `https://voxopay.test${path}`);
  }
});
