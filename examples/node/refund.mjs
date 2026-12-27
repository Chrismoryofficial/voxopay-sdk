// Refund a charge. Omit the amount for a full refund.
//   VOXOPAY_SECRET_KEY=sk_test_xxx node examples/node/refund.mjs order-10482 5000
import { VoxoPay } from '../../node/dist/index.js';

const voxo = new VoxoPay(process.env.VOXOPAY_SECRET_KEY);
const [chargeId = 'order-10482', amount] = process.argv.slice(2);

const { refund, charge } = await voxo.charges.refund(
  chargeId,
  { reason: 'Item out of stock', ...(amount ? { amount: Number(amount) } : {}) },
  { idempotencyKey: `refund-${chargeId}-${amount ?? 'full'}` },
);
console.log(`refund ${refund.id}: ${refund.status}; charge now ${charge.status}`);
