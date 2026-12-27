# voxopay (Node.js / TypeScript)

Client for the VoxoPay payment gateway API. ESM with type definitions, no
runtime dependencies; uses the global `fetch` (Node 18+).

Install it from a checkout of this repository (it is not on npm):

```bash
git clone https://github.com/Chrismoryofficial/voxopay-sdk.git
(cd voxopay-sdk/node && npm install && npm run build)
npm install ./voxopay-sdk/node      # run this in your own project
```

```ts
import { VoxoPay, VoxoPayApiError } from 'voxopay';

const voxo = new VoxoPay(process.env.VOXOPAY_SECRET_KEY!, {
  baseUrl: 'https://voxopay.com', // /v1 is added for you
  // timeoutMs: 30_000, maxRetries: 2,
});

try {
  const { charge } = await voxo.charges.create(
    { amount: '250000', currency: 'TZS', method: 'MOBILE_MONEY', customer: { phone: '255700000000' }, reference: 'order-10482' },
    { idempotencyKey: 'order-10482' },
  );
} catch (error) {
  if (error instanceof VoxoPayApiError) console.error(error.code, error.message);
}
```

Webhooks (pass the raw body, e.g. from `express.raw({ type: 'application/json' })`):

```ts
import { constructEvent, SignatureVerificationError } from 'voxopay';

const event = constructEvent(req.body /* Buffer */, req.header('x-voxo-signature'), process.env.VOXOPAY_WEBHOOK_SECRET!);
```

Resources: `charges`, `transfers`, `balances`, `subaccounts`,
`checkoutSessions`, `links`, `invoices`, `customers`, `bills`, `sms`, plus
`ping()`, `paymentMethods()`, `gateways()`, `rates()`, `convert()`,
`eventTypes()` and the low-level `request()`.

Only GET requests and requests with an idempotency key are retried.

Development: `npm install`, `npm run typecheck`, `npm test` (Node 22.6+ runs
the TypeScript tests directly), `npm run build` (emits `dist/`).

See the [repository README](../README.md) for the full guide.
