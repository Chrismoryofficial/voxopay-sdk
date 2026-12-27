/**
 * Shapes returned by the VoxoPay public API.
 *
 * Send amounts as strings written normally ("12.50" USD, "250000" TZS).
 * Amounts in responses are integers in the currency's smallest unit
 * (USD 12.50 comes back as 1250), with `amountFormatted` for display.
 * Objects may gain fields over time, so treat these as minimums.
 */

export type Mode = 'TEST' | 'LIVE';
export type PaymentMethod = 'CARD' | 'MOBILE_MONEY' | 'BANK_TRANSFER' | 'STABLECOIN';
export type PayoutMethod = 'MOBILE_MONEY' | 'BANK_TRANSFER' | 'STABLECOIN';
export type ChargeStatus = 'PENDING' | 'SUCCEEDED' | 'FAILED' | 'CANCELLED' | 'REFUNDED' | 'PARTIALLY_REFUNDED';
export type TransferStatus = 'PENDING' | 'AWAITING_APPROVAL' | 'PROCESSING' | 'SUCCEEDED' | 'FAILED' | 'REVERSED';

/** What the payer still has to do. Handle all three types. */
export type NextAction =
  | { type: 'ussd'; text?: string; [key: string]: unknown }
  | { type: 'redirect'; url: string; [key: string]: unknown }
  | { type: 'display_instructions'; title?: string; text?: string; reference?: string; [key: string]: unknown }
  | { type: string; [key: string]: unknown };

export interface Charge {
  id: string;
  object: 'charge';
  reference: string | null;
  mode: Mode;
  amount: number;
  amountFormatted: string;
  currency: string;
  method: PaymentMethod;
  status: ChargeStatus;
  source: string | null;
  country: string | null;
  description: string | null;
  metadata: Record<string, unknown>;
  fee: number;
  net: number;
  amountRefunded: number;
  refundable: number;
  paymentDetails: Record<string, unknown>;
  nextAction: NextAction | null;
  failureCode: string | null;
  failureMessage: string | null;
  paidAt: string | null;
  createdAt: string;
  updatedAt: string;
  customerId?: string;
}

export interface Refund {
  id: string;
  object: 'refund';
  transactionId: string;
  amount: number;
  amountFormatted: string;
  currency: string;
  reason: string | null;
  status: string;
  failureMessage: string | null;
  createdAt: string;
}

export interface Transfer {
  id: string;
  object: 'transfer';
  mode: Mode;
  reference: string | null;
  kind: string | null;
  amount: number;
  amountFormatted: string;
  fee: number;
  total: number;
  currency: string;
  method: PayoutMethod;
  status: TransferStatus;
  destination: Record<string, unknown>;
  destinationLabel: string | null;
  narration: string | null;
  failureCode: string | null;
  failureMessage: string | null;
  completedAt: string | null;
  createdAt: string;
  updatedAt: string;
  fx?: { sourceCurrency: string; sourceAmount: number; rate: number | string };
}

export interface Balance {
  currency: string;
  available: number;
  pending: number;
  availableFormatted: string;
  pendingFormatted: string;
  updatedAt: string | null;
}

export interface LedgerEntry {
  id: string;
  type: string;
  currency: string;
  amount: number;
  amountFormatted: string;
  balanceAfter: number;
  description: string | null;
  transactionId: string | null;
  transferId: string | null;
  refundId: string | null;
  createdAt: string;
}

export interface CheckoutSession {
  id: string;
  object: 'checkout_session';
  mode: Mode;
  amount: number;
  amountFormatted: string;
  currency: string;
  description: string | null;
  methods: string[];
  gateway: string | null;
  status: string;
  url: string;
  successUrl: string | null;
  cancelUrl: string | null;
  customer: { email: string | null; name: string | null; phone: string | null };
  metadata: Record<string, unknown>;
  transactionId: string | null;
  expiresAt: string | null;
  completedAt: string | null;
  createdAt: string;
}

/** List endpoints that paginate return this. */
export interface Page<T> {
  data: T[];
  meta: { total: number; page: number; perPage: number; pages: number };
}

export interface PageParams {
  page?: number;
  /** 1 to 100. */
  perPage?: number;
}

export interface Customer {
  email?: string;
  name?: string;
  /** International form without a plus, e.g. 255700000000. */
  phone?: string;
}

export interface CreateChargeParams {
  /** Integer, smallest currency unit. */
  amount: number | string;
  currency: string;
  method: PaymentMethod;
  customer?: Customer;
  /** ISO 3166-1 alpha-2. For mobile money an international phone number decides the country. */
  country?: string;
  network?: string;
  /** Yours, unique per business; letters, digits, dashes and underscores, up to 60. */
  reference?: string;
  description?: string;
  metadata?: Record<string, unknown>;
  returnUrl?: string;
  callbackUrl?: string;
  subaccountCode?: string;
  /** Pin one gateway id from `gateways()`. No failover when set. */
  gateway?: string;
}

export interface ListChargesParams extends PageParams {
  status?: ChargeStatus;
  method?: PaymentMethod;
  currency?: string;
  customerId?: string;
  /** YYYY-MM-DD */
  from?: string;
  /** YYYY-MM-DD */
  to?: string;
}

export interface CreateTransferParams {
  amount: number | string;
  currency: string;
  method: PayoutMethod;
  /**
   * MOBILE_MONEY: { phone, network }
   * BANK_TRANSFER: { accountNumber, bankCode, accountName }
   * STABLECOIN: { address, network }
   */
  destination: Record<string, string>;
  narration?: string;
  reference?: string;
  callbackUrl?: string;
}

export interface TransferQuote {
  amount: number;
  fee: number;
  total: number;
  currency: string;
  available: number;
  sufficient: boolean;
}

export interface CreateCheckoutSessionParams {
  amount: number | string;
  currency: string;
  description?: string;
  methods?: PaymentMethod[];
  customer?: Customer;
  successUrl?: string;
  cancelUrl?: string;
  metadata?: Record<string, unknown>;
  callbackUrl?: string;
  /** 5 to 1440. */
  expiresInMinutes?: number;
  /** Pin the session to one gateway id from `gateways()`. */
  gateway?: string;
}

export interface WebhookEvent<T = Record<string, unknown>> {
  id: string;
  /** e.g. charge.succeeded, transfer.failed */
  type: string;
  mode: Mode;
  createdAt: string;
  data: T;
}

export type ChargeEvent = WebhookEvent<{ charge: Charge }>;
export type RefundEvent = WebhookEvent<{ refund: Refund; charge: Charge }>;
export type TransferEvent = WebhookEvent<{ transfer: Transfer }>;

/** Anything else the API returns, kept loose. */
export type ApiObject = Record<string, unknown>;
