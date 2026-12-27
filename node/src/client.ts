import {
  ConflictError,
  RateLimitError,
  ServerError,
  VoxoPayApiError,
  VoxoPayConnectionError,
  errorFromResponse,
} from './errors.ts';
import type {
  ApiObject,
  Balance,
  Charge,
  CheckoutSession,
  CreateChargeParams,
  CreateCheckoutSessionParams,
  CreateTransferParams,
  LedgerEntry,
  ListChargesParams,
  Page,
  PageParams,
  Refund,
  Transfer,
  TransferQuote,
} from './types.ts';

export const VERSION = '0.1.0';

/** The hosted VoxoPay service. */
export const DEFAULT_BASE_URL = 'https://voxopay.com';

export type FetchLike = (input: string, init: {
  method: string;
  headers: Record<string, string>;
  body?: string;
  signal?: AbortSignal;
}) => Promise<{ status: number; text(): Promise<string>; headers: { get(name: string): string | null } }>;

export interface ClientOptions {
  /** The VoxoPay address. Default https://voxopay.com. `/v1` is added for you. */
  baseUrl?: string;
  /** Per-attempt timeout in milliseconds. Default 30000. */
  timeoutMs?: number;
  /** Extra attempts for GETs and for writes sent with an idempotency key. Default 2. */
  maxRetries?: number;
  /** Defaults to the global fetch (Node 18+). */
  fetch?: FetchLike;
  /** For tests. */
  sleep?: (ms: number) => Promise<void>;
}

export interface RequestOptions {
  /**
   * Sent as the Idempotency-Key header. Use something stable from your own
   * system (an order id), never a fresh random value per attempt.
   * Writes are retried automatically only when this is set.
   */
  idempotencyKey?: string;
}

type Query = Record<string, string | number | boolean | undefined | null>;

/**
 * Field names that hold money. Send a string such as "12.50", or an integer
 * in the smallest unit. A number with a fraction is always a bug.
 */
const AMOUNT_FIELDS = new Set(['amount', 'minAmount', 'unitPrice', 'expectedFee']);

function assertIntegerAmounts(value: unknown, path = ''): void {
  if (Array.isArray(value)) {
    value.forEach((item, i) => assertIntegerAmounts(item, `${path}[${i}]`));
    return;
  }
  if (value === null || typeof value !== 'object') return;
  for (const [key, inner] of Object.entries(value)) {
    const here = path === '' ? key : `${path}.${key}`;
    if (typeof inner === 'number' && AMOUNT_FIELDS.has(key) && !Number.isInteger(inner)) {
      throw new TypeError(`${here} must be a string such as "12.50" (or an integer in the smallest unit), not the number ${inner}.`);
    }
    if (typeof inner === 'string' && AMOUNT_FIELDS.has(key) && !/^\d+(\.\d{1,8})?$/.test(inner)) {
      throw new TypeError(`${here} must be written like "12.50" or "250000", not ${JSON.stringify(inner)}.`);
    }
    assertIntegerAmounts(inner, here);
  }
}

const id = (value: string): string => {
  if (value === '') throw new TypeError('An id is required.');
  return encodeURIComponent(value);
};

/**
 * A client for the VoxoPay public API.
 *
 * ```ts
 * const voxo = new VoxoPay(process.env.VOXOPAY_SECRET_KEY!, { baseUrl: 'https://voxopay.com' });
 * ```
 *
 * Only GET requests, and writes sent with an idempotency key, are ever
 * retried automatically. A POST without a key is sent exactly once.
 */
export class VoxoPay {
  readonly baseUrl: string;
  readonly #apiKey: string;
  readonly #timeoutMs: number;
  readonly #maxRetries: number;
  readonly #fetch: FetchLike;
  readonly #sleep: (ms: number) => Promise<void>;

  readonly charges: Charges;
  readonly transfers: Transfers;
  readonly balances: Balances;
  readonly subaccounts: Subaccounts;
  readonly checkoutSessions: CheckoutSessions;
  readonly links: Links;
  readonly invoices: Invoices;
  readonly customers: Customers;
  readonly bills: Bills;
  readonly sms: Sms;

  constructor(apiKey: string, options: ClientOptions = {}) {
    if (!apiKey.startsWith('sk_test_') && !apiKey.startsWith('sk_live_')) {
      throw new TypeError('Use a secret key (sk_test_… or sk_live_…). Publishable pk_ keys belong in browsers, not here.');
    }
    const baseUrl = options.baseUrl ?? DEFAULT_BASE_URL;
    if (!/^https?:\/\//i.test(baseUrl)) {
      throw new TypeError(`baseUrl must be an http(s) address, for example ${DEFAULT_BASE_URL}.`);
    }
    const fetchImpl = options.fetch ?? (globalThis.fetch as unknown as FetchLike | undefined);
    if (fetchImpl === undefined) {
      throw new TypeError('No fetch implementation found. Use Node 18+ or pass options.fetch.');
    }

    this.#apiKey = apiKey;
    this.baseUrl = baseUrl.replace(/\/+$/, '').replace(/\/v1$/, '');
    this.#timeoutMs = options.timeoutMs ?? 30_000;
    this.#maxRetries = Math.max(0, options.maxRetries ?? 2);
    this.#fetch = fetchImpl;
    this.#sleep = options.sleep ?? ((ms) => new Promise((resolve) => setTimeout(resolve, ms)));

    this.charges = new Charges(this);
    this.transfers = new Transfers(this);
    this.balances = new Balances(this);
    this.subaccounts = new Subaccounts(this);
    this.checkoutSessions = new CheckoutSessions(this);
    this.links = new Links(this);
    this.invoices = new Invoices(this);
    this.customers = new Customers(this);
    this.bills = new Bills(this);
    this.sms = new Sms(this);
  }

  /** True for an sk_test_ key: nothing it does moves real money. */
  get isTestMode(): boolean {
    return this.#apiKey.startsWith('sk_test_');
  }

  // ── reference data ─────────────────────────────────────────────────────

  /** GET /v1/ping — confirms the key, and says which business and mode. */
  ping(): Promise<ApiObject> {
    return this.request('GET', '/ping');
  }

  /** GET /v1/methods — what can be charged right now, per currency. */
  paymentMethods(country?: string): Promise<ApiObject> {
    return this.request('GET', '/methods', { query: { country } });
  }

  /** GET /v1/gateways — the ids a charge may name in `gateway`. */
  gateways(): Promise<ApiObject> {
    return this.request('GET', '/gateways');
  }

  /** GET /v1/rates — stored exchange rates (units per 1 USD). */
  rates(): Promise<ApiObject> {
    return this.request('GET', '/rates');
  }

  /** POST /v1/convert — converts at the platform's rates. Read-only. */
  convert(amount: number | string, from: string, to: string): Promise<ApiObject> {
    return this.request('POST', '/convert', { body: { amount, from, to } });
  }

  /** GET /v1/events — webhook event types and the signing scheme. */
  eventTypes(): Promise<ApiObject> {
    return this.request('GET', '/events');
  }

  // ── transport ──────────────────────────────────────────────────────────

  /** Send a request to `/v1{path}` and return the parsed JSON. */
  async request<T = ApiObject>(
    method: 'GET' | 'POST',
    path: string,
    opts: { query?: Query; body?: unknown; idempotencyKey?: string | undefined } = {},
  ): Promise<T> {
    if (opts.body !== undefined) assertIntegerAmounts(opts.body);

    let url = `${this.baseUrl}/v1${path}`;
    if (opts.query) {
      const params = new URLSearchParams();
      for (const [key, value] of Object.entries(opts.query)) {
        if (value !== undefined && value !== null && value !== '') params.append(key, String(value));
      }
      const qs = params.toString();
      if (qs !== '') url += `?${qs}`;
    }

    const headers: Record<string, string> = {
      Authorization: `Bearer ${this.#apiKey}`,
      Accept: 'application/json',
      'User-Agent': `voxopay-node/${VERSION}`,
    };
    let body: string | undefined;
    if (opts.body !== undefined) {
      headers['Content-Type'] = 'application/json';
      body = JSON.stringify(opts.body);
    }
    if (opts.idempotencyKey !== undefined) {
      if (opts.idempotencyKey === '' || opts.idempotencyKey.length > 120) {
        throw new TypeError('An idempotency key must be 1 to 120 characters.');
      }
      headers['Idempotency-Key'] = opts.idempotencyKey;
    }

    // The rule that prevents duplicate charges: only a GET, or a write the
    // server can deduplicate by its Idempotency-Key, is ever retried.
    const retryable = method === 'GET' || opts.idempotencyKey !== undefined;

    for (let attempt = 0; ; attempt++) {
      const canRetry = retryable && attempt < this.#maxRetries;
      let status: number;
      let text: string;

      const controller = new AbortController();
      const timer = setTimeout(() => controller.abort(), this.#timeoutMs);
      try {
        const init: Parameters<FetchLike>[1] = { method, headers, signal: controller.signal };
        if (body !== undefined) init.body = body;
        const response = await this.#fetch(url, init);
        status = response.status;
        text = await response.text();
      } catch (cause) {
        if (canRetry) {
          await this.#sleep(this.#backoff(attempt));
          continue;
        }
        const reason = cause instanceof Error ? cause.message : String(cause);
        const hint = method === 'GET' ? '' : ` The outcome of this ${method} is unknown; retry it only with the same idempotency key.`;
        throw new VoxoPayConnectionError(`Could not reach VoxoPay: ${reason}.${hint}`, { cause });
      } finally {
        clearTimeout(timer);
      }

      if (status >= 200 && status < 300) {
        if (text === '') return {} as T;
        try {
          return JSON.parse(text) as T;
        } catch {
          throw new VoxoPayApiError({ status, code: 'invalid_response', message: 'VoxoPay returned a response that is not JSON.', rawBody: text });
        }
      }

      const error = errorFromResponse(status, text);
      if (canRetry && shouldRetry(error)) {
        const retryAfter = error instanceof RateLimitError ? error.retryAfter : undefined;
        await this.#sleep(this.#backoff(attempt, retryAfter));
        continue;
      }
      throw error;
    }
  }

  #backoff(attempt: number, retryAfterSeconds?: number): number {
    if (retryAfterSeconds !== undefined && retryAfterSeconds > 0) return Math.min(retryAfterSeconds, 60) * 1000;
    const base = Math.min(500 * 2 ** attempt, 8000);
    return base / 2 + Math.random() * (base / 2);
  }
}

function shouldRetry(error: VoxoPayApiError): boolean {
  return (
    error instanceof ServerError ||
    error instanceof RateLimitError ||
    (error instanceof ConflictError && error.code === 'idempotency_in_progress')
  );
}

// ── resources ────────────────────────────────────────────────────────────

class Resource {
  protected readonly client: VoxoPay;
  constructor(client: VoxoPay) {
    this.client = client;
  }
}

/** /v1/charges — taking payments, and refunding them. */
export class Charges extends Resource {
  /**
   * A new charge is usually PENDING. Do not fulfil until `charge.succeeded`
   * arrives or `retrieve()` says SUCCEEDED.
   */
  create(params: CreateChargeParams, options: RequestOptions = {}): Promise<{ charge: Charge }> {
    return this.client.request('POST', '/charges', { body: params, idempotencyKey: options.idempotencyKey });
  }
  /** By charge id, or by your own reference. */
  retrieve(chargeId: string): Promise<{ charge: Charge }> {
    return this.client.request('GET', `/charges/${id(chargeId)}`);
  }
  list(params: ListChargesParams = {}): Promise<Page<Charge>> {
    return this.client.request('GET', '/charges', { query: { ...params } });
  }
  /** Ask the provider again, for a missed webhook or while on localhost. */
  sync(chargeId: string): Promise<{ charge: Charge }> {
    return this.client.request('POST', `/charges/${id(chargeId)}/sync`, { body: {} });
  }
  /** Omit amount for a full refund. */
  refund(
    chargeId: string,
    params: { amount?: number | string; reason?: string } = {},
    options: RequestOptions = {},
  ): Promise<{ refund: Refund; charge: Charge }> {
    return this.client.request('POST', `/charges/${id(chargeId)}/refunds`, { body: params, idempotencyKey: options.idempotencyKey });
  }
  listRefunds(chargeId: string): Promise<{ refunds: Refund[] }> {
    return this.client.request('GET', `/charges/${id(chargeId)}/refunds`);
  }
}

/** /v1/transfers — payouts from your balance. */
export class Transfers extends Resource {
  /** Always pass an idempotency key keyed on the withdrawal in your own system. */
  create(params: CreateTransferParams, options: RequestOptions = {}): Promise<{ transfer: Transfer }> {
    return this.client.request('POST', '/transfers', { body: params, idempotencyKey: options.idempotencyKey });
  }
  retrieve(transferId: string): Promise<{ transfer: Transfer }> {
    return this.client.request('GET', `/transfers/${id(transferId)}`);
  }
  list(params: PageParams & { status?: string } = {}): Promise<Page<Transfer>> {
    return this.client.request('GET', '/transfers', { query: { ...params } });
  }
  /** Prices a payout without creating it. */
  quote(params: { amount: number | string; currency: string; method: CreateTransferParams['method'] }): Promise<TransferQuote> {
    return this.client.request('POST', '/transfers/quote', { body: params });
  }
}

/** /v1/balances and /v1/ledger. */
export class Balances extends Resource {
  list(): Promise<{ balances: Balance[] }> {
    return this.client.request('GET', '/balances');
  }
  ledger(params: PageParams & { currency?: string } = {}): Promise<Page<LedgerEntry>> {
    return this.client.request('GET', '/ledger', { query: { ...params } });
  }
}

/** /v1/subaccounts — split payments with a partner. */
export class Subaccounts extends Resource {
  list(): Promise<{ subaccounts: ApiObject[] }> {
    return this.client.request('GET', '/subaccounts');
  }
  create(
    params: {
      name: string;
      currency: string;
      /** 0.01 to 100. */
      sharePercent: number;
      code?: string;
      settlementType?: 'MOBILE_MONEY' | 'BANK_ACCOUNT' | 'CRYPTO_WALLET';
      settlementDetails?: Record<string, unknown>;
    },
    options: RequestOptions = {},
  ): Promise<{ subaccount: ApiObject }> {
    return this.client.request('POST', '/subaccounts', { body: params, idempotencyKey: options.idempotencyKey });
  }
  settle(subaccountId: string, options: RequestOptions = {}): Promise<{ transfer: Transfer; subaccount: ApiObject }> {
    return this.client.request('POST', `/subaccounts/${id(subaccountId)}/settle`, { body: {}, idempotencyKey: options.idempotencyKey });
  }
}

/** /v1/checkout-sessions — a hosted payment page. */
export class CheckoutSessions extends Resource {
  /** Send the payer to `session.url`; fulfil on the webhook, not the return. */
  create(params: CreateCheckoutSessionParams, options: RequestOptions = {}): Promise<{ session: CheckoutSession }> {
    return this.client.request('POST', '/checkout-sessions', { body: params, idempotencyKey: options.idempotencyKey });
  }
  retrieve(sessionId: string): Promise<{ session: CheckoutSession; charge: Charge | null }> {
    return this.client.request('GET', `/checkout-sessions/${id(sessionId)}`);
  }
}

/** /v1/links — reusable payment links. */
export class Links extends Resource {
  create(
    params: {
      title: string;
      currency: string;
      amount?: number | string;
      minAmount?: number | string;
      description?: string;
      slug?: string;
      methods?: string[];
      singleUse?: boolean;
      redirectUrl?: string;
    },
    options: RequestOptions = {},
  ): Promise<{ link: ApiObject }> {
    return this.client.request('POST', '/links', { body: params, idempotencyKey: options.idempotencyKey });
  }
  /** By id or slug. */
  retrieve(linkId: string): Promise<{ link: ApiObject }> {
    return this.client.request('GET', `/links/${id(linkId)}`);
  }
  list(params: PageParams = {}): Promise<Page<ApiObject>> {
    return this.client.request('GET', '/links', { query: { ...params } });
  }
  deactivate(linkId: string): Promise<{ link: ApiObject }> {
    return this.client.request('POST', `/links/${id(linkId)}/deactivate`, { body: {} });
  }
}

/** /v1/invoices. */
export class Invoices extends Resource {
  create(
    params: {
      currency: string;
      customer: { email: string; name: string; address?: string };
      items: Array<{ description: string; quantity?: number; unitPrice: number | string }>;
      /** Basis points: 1800 is 18%. */
      /** The tax rate as a percentage: 18 is 18%. */
      taxPercent?: number | string;
      /** The same rate times 100 (1800 is 18%); taxPercent is simpler. */
      taxBp?: number;
      /** YYYY-MM-DD */
      dueDate?: string;
      notes?: string;
      send?: boolean;
    },
    options: RequestOptions = {},
  ): Promise<{ invoice: ApiObject }> {
    return this.client.request('POST', '/invoices', { body: params, idempotencyKey: options.idempotencyKey });
  }
  /** By id or invoice number. */
  retrieve(invoiceId: string): Promise<{ invoice: ApiObject }> {
    return this.client.request('GET', `/invoices/${id(invoiceId)}`);
  }
  list(params: PageParams & { status?: 'DRAFT' | 'SENT' | 'PAID' | 'VOID' } = {}): Promise<Page<ApiObject>> {
    return this.client.request('GET', '/invoices', { query: { ...params } });
  }
  send(invoiceId: string): Promise<{ invoice: ApiObject }> {
    return this.client.request('POST', `/invoices/${id(invoiceId)}/send`, { body: {} });
  }
}

/** /v1/customers. */
export class Customers extends Resource {
  create(
    params: { email: string; name?: string; phone?: string; metadata?: Record<string, unknown> },
    options: RequestOptions = {},
  ): Promise<{ customer: ApiObject }> {
    return this.client.request('POST', '/customers', { body: params, idempotencyKey: options.idempotencyKey });
  }
  retrieve(customerId: string): Promise<{ customer: ApiObject }> {
    return this.client.request('GET', `/customers/${id(customerId)}`);
  }
  list(params: PageParams & { email?: string } = {}): Promise<Page<ApiObject>> {
    return this.client.request('GET', '/customers', { query: { ...params } });
  }
}

/** /v1/bills — pay billers from your balance. Live keys only. */
export class Bills extends Resource {
  billers(params: { category?: string; country?: string; q?: string } = {}): Promise<{ billers: ApiObject[]; categories: string[] }> {
    return this.client.request('GET', '/bills/billers', { query: { ...params } });
  }
  biller(billerId: string): Promise<{ biller: ApiObject }> {
    return this.client.request('GET', `/bills/billers/${id(billerId)}`);
  }
  quote(billerId: string, amount: number | string): Promise<{ quote: ApiObject }> {
    return this.client.request('POST', '/bills/quote', { body: { billerId, amount } });
  }
  lookup(billerId: string, details: Record<string, string>): Promise<{ lookup: ApiObject }> {
    return this.client.request('POST', '/bills/lookup', { body: { billerId, details } });
  }
  /** The API refuses a bill payment without an idempotency key, so it is required here. */
  pay(
    params: { billerId: string; amount: number | string; details: Record<string, string>; customerName?: string; expectedFee?: number },
    options: { idempotencyKey: string },
  ): Promise<{ payment: ApiObject }> {
    if (!options || !options.idempotencyKey) throw new TypeError('bills.pay needs an idempotencyKey.');
    return this.client.request('POST', '/bills/payments', { body: params, idempotencyKey: options.idempotencyKey });
  }
  payment(paymentId: string): Promise<{ payment: ApiObject }> {
    return this.client.request('GET', `/bills/payments/${id(paymentId)}`);
  }
  payments(params: PageParams & { status?: string; billerId?: string } = {}): Promise<Page<ApiObject>> {
    return this.client.request('GET', '/bills/payments', { query: { ...params } });
  }
}

/** /v1/sms — sender IDs and bulk SMS. Live keys only. */
export class Sms extends Resource {
  senderIdFee(): Promise<{ fee: ApiObject }> {
    return this.client.request('GET', '/sms/sender-ids/fee');
  }
  senderIds(): Promise<{ senderIds: ApiObject[]; fee: ApiObject }> {
    return this.client.request('GET', '/sms/sender-ids');
  }
  senderId(requestId: string): Promise<{ senderId: ApiObject }> {
    return this.client.request('GET', `/sms/sender-ids/${id(requestId)}`);
  }
  requestSenderId(
    params: { senderId: string; justification?: string; expectedFee?: number },
    options: RequestOptions = {},
  ): Promise<{ senderId: ApiObject; fee: ApiObject }> {
    return this.client.request('POST', '/sms/sender-ids', { body: params, idempotencyKey: options.idempotencyKey });
  }
  credits(): Promise<ApiObject> {
    return this.client.request('GET', '/sms/credits');
  }
  quote(body: string): Promise<{ quote: ApiObject }> {
    return this.client.request('POST', '/sms/quote', { body: { body } });
  }
  /** One message to up to 1,000 numbers. */
  send(
    params: { senderId: string; recipients: string[]; body: string },
    options: RequestOptions = {},
  ): Promise<{ queued: number; failed: Array<{ reason?: string; [key: string]: unknown }>; creditBalance: number }> {
    return this.client.request('POST', '/sms/messages', { body: params, idempotencyKey: options.idempotencyKey });
  }
}
