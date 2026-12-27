// Pay out to a mobile money wallet: quote, then send with an idempotency key.
//   VOXOPAY_SECRET_KEY=sk_test_xxx node examples/node/payout.mjs
import { VoxoPay, VoxoPayApiError } from '../../node/dist/index.js';

const voxo = new VoxoPay(process.env.VOXOPAY_SECRET_KEY);

const quote = await voxo.transfers.quote({ amount: '50000', currency: 'TZS', method: 'MOBILE_MONEY' });
console.log(`fee ${quote.fee}, total ${quote.total}, available ${quote.available}`);
if (!quote.sufficient) process.exit(1);

try {
  const { transfer } = await voxo.transfers.create(
    {
      amount: '50000',
      currency: 'TZS',
      method: 'MOBILE_MONEY',
      destination: { phone: '255700000000', network: 'MPESA' },
      narration: 'Supplier payment, invoice 311',
      reference: 'payout-311',
    },
    { idempotencyKey: 'payout-311' }, // a retry after a timeout cannot pay twice
  );
  console.log(`transfer ${transfer.id} is ${transfer.status}`); // final status arrives by webhook
} catch (error) {
  if (error instanceof VoxoPayApiError) console.error(`refused: ${error.code} (${error.message})`);
  else throw error;
}
