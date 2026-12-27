# Contributing

Thank you for helping improve the VoxoPay integration kit.

## Ground rules

- **The API is the source of truth.** Only wrap endpoints, fields, headers
  and events that the public `/v1` API actually provides. If something here
  disagrees with the API, open an issue describing what you observed.
- **Keep the three clients the same shape.** A change to one (a new method, a
  new option, a retry rule) should land in PHP, Node and Python together.
- **No runtime dependencies.** PHP uses `ext-curl`, Node uses the global
  `fetch`, Python uses the standard library.
- **Never auto-retry a non-idempotent write.** Only GET requests and requests
  sent with an idempotency key may be retried. Tests enforce this.
- **No real data.** Tests and examples use placeholders such as
  `sk_test_xxx`, `whsec_test_secret` and `+255700000000`. Never commit real
  keys, secrets, phone numbers or customer details.

## Running the tests

All suites run offline with fake HTTP transports.

```bash
# PHP 8.1+
php php/tests/run.php

# Node 22.6+ (runs the TypeScript sources directly)
cd node && npm install && npm run typecheck && npm test

# Python 3.9+
cd python && python -m unittest discover -s tests -v
```

## Pull requests

1. Fork and branch from `main`.
2. Add or update tests for every behaviour change.
3. Update `CHANGELOG.md` under **Unreleased**.
4. Make sure all three suites pass.

Report security problems privately; see [SECURITY.md](SECURITY.md).
