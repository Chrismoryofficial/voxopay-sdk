/** Base class for everything this SDK throws. */
export class VoxoPayError extends Error {
  constructor(message: string, options?: { cause?: unknown }) {
    super(message, options);
    this.name = new.target.name;
  }
}

/**
 * No response was received (DNS, TLS, refused connection, timeout).
 *
 * For a POST the outcome is unknown: retry it only with the same
 * Idempotency-Key you sent the first time.
 */
export class VoxoPayConnectionError extends VoxoPayError {}

/** A webhook's X-Voxo-Signature header did not verify. Respond 400. */
export class SignatureVerificationError extends VoxoPayError {}

export interface ApiErrorInit {
  status: number;
  code: string;
  message: string;
  details?: Record<string, unknown>;
  reference?: string | undefined;
  rawBody?: string | undefined;
}

/**
 * The API answered with `{ "error": { code, message, details?, reference? } }`.
 * Branch on `code`, never on `message`.
 */
export class VoxoPayApiError extends VoxoPayError {
  readonly status: number;
  readonly code: string;
  readonly details: Record<string, unknown>;
  readonly reference: string | undefined;
  readonly rawBody: string | undefined;

  constructor(init: ApiErrorInit) {
    super(init.message);
    this.status = init.status;
    this.code = init.code;
    this.details = init.details ?? {};
    this.reference = init.reference;
    this.rawBody = init.rawBody;
  }
}

/** 400 / 422: malformed or failed validation. `details.fields` names the fields. */
export class InvalidRequestError extends VoxoPayApiError {}
/** 401: the key is missing, wrong, expired or revoked. */
export class AuthenticationError extends VoxoPayApiError {}
/** 403: the key cannot do this (scope, IP allowlist, live access). */
export class PermissionError extends VoxoPayApiError {}
/** 404: no such object, or not yours. */
export class NotFoundError extends VoxoPayApiError {}
/** 409: for example an Idempotency-Key reused with a different body. */
export class ConflictError extends VoxoPayApiError {}
/** 5xx: server-side failure. Safe to retry with the same Idempotency-Key. */
export class ServerError extends VoxoPayApiError {}

/** 429: rate limited. */
export class RateLimitError extends VoxoPayApiError {
  /** Seconds to wait, from `error.details.retryAfter`, when present. */
  get retryAfter(): number | undefined {
    const value = this.details['retryAfter'];
    const n = typeof value === 'number' ? value : Number(value);
    return Number.isFinite(n) ? n : undefined;
  }
}

export function errorFromResponse(status: number, rawBody: string): VoxoPayApiError {
  let error: Record<string, unknown> = {};
  try {
    const parsed: unknown = JSON.parse(rawBody);
    if (parsed !== null && typeof parsed === 'object' && 'error' in parsed) {
      const inner = (parsed as { error: unknown }).error;
      if (inner !== null && typeof inner === 'object') error = inner as Record<string, unknown>;
    }
  } catch {
    // Not JSON: fall through to a generic error.
  }

  const init: ApiErrorInit = {
    status,
    code: typeof error['code'] === 'string' ? error['code'] : `http_${status}`,
    message: typeof error['message'] === 'string' ? error['message'] : `VoxoPay answered HTTP ${status}.`,
    details:
      error['details'] !== null && typeof error['details'] === 'object'
        ? (error['details'] as Record<string, unknown>)
        : {},
    reference: typeof error['reference'] === 'string' ? error['reference'] : undefined,
    rawBody,
  };

  if (status === 400 || status === 422) return new InvalidRequestError(init);
  if (status === 401) return new AuthenticationError(init);
  if (status === 403) return new PermissionError(init);
  if (status === 404) return new NotFoundError(init);
  if (status === 409) return new ConflictError(init);
  if (status === 429) return new RateLimitError(init);
  if (status >= 500) return new ServerError(init);
  return new VoxoPayApiError(init);
}
