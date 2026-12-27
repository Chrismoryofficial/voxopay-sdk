// Create a mobile-money charge, then check its status.
//
//   cd node && npm install && npm run build
//   VOXOPAY_SECRET_KEY=sk_test_xxx VOXOPAY_BASE_URL=https://voxopay.com node ../examples/node/create-charge.mjs
import { VoxoPay, VoxoPayApiError } from '../../node/dist/index.js';

const voxo = new VoxoPay(process.env.VOXOPAY_SECRET_KEY, { baseUrl: process.env.VOXOPAY_BASE_URL });
const orderId = `order-${process.argv[2] ?? '10482'}`;

try {
  const { charge } = await voxo.charges.create(
    {
      amount: 250000, // TZS has no minor unit: this is TZS 250,000
      currency: 'TZS',
      method: 'MOBILE_MONEY',
      customer: { phone: '255700000000' }, // international form, no plus
      network: 'MPESA',
      reference: orderId,
      description: `Order ${orderId}`,
      metadata: { order_id: orderId },
    },
    { idempotencyKey: orderId }, // stable per order, so a retry cannot charge twice
  );

  console.log(`Charge ${charge.id} is ${charge.status}`);
  if (charge.nextAction?.type === 'redirect') console.log(`Send the payer to: ${charge.nextAction.url}`);
  else if (charge.nextAction?.text) console.log(`Tell the payer: ${charge.nextAction.text}`);

  // PENDING is not paid. Fulfil on the charge.succeeded webhook, or poll:
  const latest = await voxo.charges.retrieve(charge.id);
  console.log(`Now: ${latest.charge.status}`);
} catch (error) {
  if (error instanceof VoxoPayApiError) {
    console.error(`Refused: ${error.code} (${error.message})`);
    process.exit(1);
  }
  throw error;
}
