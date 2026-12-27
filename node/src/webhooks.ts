import { createHmac, timingSafeEqual } from 'node:crypto';
import { SignatureVerificationError } from './errors.ts';
import type { WebhookEvent } from './types.ts';

export const SIGNATURE_HEADER = 'x-voxo-signature';
export const EVENT_ID_HEADER = 'x-voxo-event-id';
export const DEFAULT_TOLERANCE_SECONDS = 300;

export interface VerifyOptions {
  /** Maximum age of the signed timestamp, in seconds. Default 300. 0 disables the check. */
  toleranceSeconds?: number;
  /** Current time in unix seconds; for tests. */
  now?: number;
}

/** The hex HMAC-SHA256 of `"<timestamp>.<raw body>"`. */
export function computeSignature(timestamp: number, rawBody: string | Uint8Array, secret: string): string {
  const hmac = createHmac('sha256', secret);
  hmac.update(`${timestamp}.`);
  hmac.update(rawBody);
  return hmac.digest('hex');
}

/**
 * Verify an `X-Voxo-Signature` header (`t=<unix>,v1=<hex>`) against the raw
 * request body. Pass the body exactly as received (a string or Buffer), never
 * re-serialised JSON. Throws SignatureVerificationError on any mismatch.
 */
export function verifySignature(
  rawBody: string | Uint8Array,
  signatureHeader: string | null | undefined,
  secrets: string | readonly string[],
  options: VerifyOptions = {},
): void {
  if (signatureHeader === null || signatureHeader === undefined || signatureHeader.trim() === '') {
    throw new SignatureVerificationError('The X-Voxo-Signature header is missing.');
  }

  let timestamp: number | undefined;
  const signatures: string[] = [];

  for (const part of signatureHeader.split(',')) {
    const index = part.indexOf('=');
    if (index < 0) continue;
    const key = part.slice(0, index).trim();
    const value = part.slice(index + 1).trim();
    if (key === 't' && /^\d+$/.test(value)) timestamp = Number(value);
    else if (key === 'v1' && value !== '') signatures.push(value.toLowerCase());
  }

  if (timestamp === undefined || signatures.length === 0) {
    throw new SignatureVerificationError('The X-Voxo-Signature header is malformed.');
  }

  const secretList = (typeof secrets === 'string' ? [secrets] : [...secrets]).filter((s) => s !== '');
  if (secretList.length === 0) {
    throw new SignatureVerificationError('No webhook signing secret was configured.');
  }

  let matched = false;
  for (const secret of secretList) {
    const expected = Buffer.from(computeSignature(timestamp, rawBody, secret), 'utf8');
    for (const signature of signatures) {
      const given = Buffer.from(signature, 'utf8');
      // Constant-time comparison; lengths are compared first because
      // timingSafeEqual requires equal-length inputs.
      if (given.length === expected.length && timingSafeEqual(given, expected)) matched = true;
    }
  }

  if (!matched) {
    throw new SignatureVerificationError('The webhook signature does not match.');
  }

  const tolerance = options.toleranceSeconds ?? DEFAULT_TOLERANCE_SECONDS;
  const now = options.now ?? Math.floor(Date.now() / 1000);
  if (tolerance > 0 && Math.abs(now - timestamp) > tolerance) {
    throw new SignatureVerificationError('The webhook timestamp is outside the allowed window.');
  }
}

/** Verify, then parse the event. */
export function constructEvent<T = Record<string, unknown>>(
  rawBody: string | Uint8Array,
  signatureHeader: string | null | undefined,
  secrets: string | readonly string[],
  options: VerifyOptions = {},
): WebhookEvent<T> {
  verifySignature(rawBody, signatureHeader, secrets, options);

  const text = typeof rawBody === 'string' ? rawBody : Buffer.from(rawBody).toString('utf8');
  let parsed: unknown;
  try {
    parsed = JSON.parse(text);
  } catch {
    throw new SignatureVerificationError('The webhook body is not valid JSON.');
  }
  if (parsed === null || typeof parsed !== 'object') {
    throw new SignatureVerificationError('The webhook body is not a JSON object.');
  }
  return parsed as WebhookEvent<T>;
}

/** Build a header value, for testing your own handler. */
export function generateTestHeader(rawBody: string, secret: string, timestamp = Math.floor(Date.now() / 1000)): string {
  return `t=${timestamp},v1=${computeSignature(timestamp, rawBody, secret)}`;
}
