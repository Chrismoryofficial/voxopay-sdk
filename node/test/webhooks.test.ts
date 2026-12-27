import { test } from 'node:test';
import assert from 'node:assert/strict';
import { createHmac } from 'node:crypto';
import { SignatureVerificationError, constructEvent, generateTestHeader, verifySignature } from '../src/index.ts';
import type { ChargeEvent } from '../src/index.ts';

const secret = 'whsec_test_secret';
const body =
  '{"id":"evt_1","type":"charge.succeeded","mode":"TEST","createdAt":"2026-01-01T00:00:00Z","data":{"charge":{"id":"ch_1","status":"SUCCEEDED"}}}';
const now = 1767225600;

test('verifies a valid signature and returns the event', () => {
  const signature = createHmac('sha256', secret).update(`${now}.${body}`).digest('hex');
  const event = constructEvent<ChargeEvent['data']>(body, `t=${now},v1=${signature}`, secret, { now: now + 10 });
  assert.equal(event.type, 'charge.succeeded');
  assert.equal(event.data.charge.id, 'ch_1');
});

test('accepts a Buffer body', () => {
  const header = generateTestHeader(body, secret, now);
  verifySignature(Buffer.from(body, 'utf8'), header, secret, { now });
});

test('rejects tampering, the wrong secret, bad headers and old timestamps', () => {
  const header = generateTestHeader(body, secret, now);
  const bad: Array<() => void> = [
    () => verifySignature(`${body} `, header, secret, { now }),
    () => verifySignature(body, header, 'whsec_other', { now }),
    () => verifySignature(body, 'garbage', secret, { now }),
    () => verifySignature(body, undefined, secret, { now }),
    () => verifySignature(body, `t=${now},v1=abc`, secret, { now }),
    () => verifySignature(body, header, secret, { now: now + 301 }),
    () => verifySignature(body, header, '', { now }),
  ];
  for (const fn of bad) assert.throws(fn, SignatureVerificationError);
});

test('accepts any of several secrets', () => {
  const header = generateTestHeader(body, 'whsec_new', now);
  verifySignature(body, header, ['whsec_old', 'whsec_new'], { now });
});
