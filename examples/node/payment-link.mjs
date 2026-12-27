// A shareable payment link. Leave out `amount` to let the payer choose.
//   VOXOPAY_SECRET_KEY=sk_test_xxx node examples/node/payment-link.mjs
import { VoxoPay } from '../../node/dist/index.js';

const voxo = new VoxoPay(process.env.VOXOPAY_SECRET_KEY);
const { link } = await voxo.links.create(
  { title: 'Weekend safari deposit', currency: 'TZS', amount: '150000', redirectUrl: 'https://your-site.example/thanks' },
  { idempotencyKey: 'link-safari-deposit' },
);
console.log(`Share this: ${link.url}`);
