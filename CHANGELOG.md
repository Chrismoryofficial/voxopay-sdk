# Changelog

All notable changes to this project are documented here. The format follows
[Keep a Changelog](https://keepachangelog.com/en/1.1.0/) and the clients use
[Semantic Versioning](https://semver.org/).

## [Unreleased]

### Changed

- Amounts are written as strings in the docs and examples (`"12.50"`); the clients
  check the string format before sending. Whole numbers still mean the smallest unit.
- Invoice examples use `taxPercent` (18 = 18%).

### Added

- `gateway` on checkout sessions (pins the session to one gateway, as on charges).

## [0.1.0] - 2026-12-27

### Added

- The clients default to `https://voxopay.com`; `base_url` / `baseUrl` is
  only needed for another address.
- Examples for hosted checkout end to end, payment links, invoices, payouts
  and refunds; webhook handlers for Express, Next.js, Laravel, Flask, FastAPI
  and Django; a browser pay button; cURL scripts.
- Standalone webhook verifiers for Go, Ruby, Java, C# and the shell, all
  checked against a shared test vector in CI.

- PHP, Node/TypeScript and Python clients for the VoxoPay public API (`/v1`):
  reference data, charges, refunds, payouts, balances and ledger,
  subaccounts, checkout sessions, payment links, invoices, customers, bill
  payments and bulk SMS.
- Webhook signature verification (`X-Voxo-Signature`, HMAC-SHA256 over
  `"<t>.<raw body>"`, constant-time compare, 300-second timestamp window).
- Typed errors mapped from HTTP status, carrying the API's `error.code`,
  `details` and `reference`.
- Automatic retries for GET requests and for writes sent with an idempotency
  key only. Writes without a key are never retried.
- A guard that refuses non-integer amounts before sending.
- Runnable examples and offline test suites for each language.
