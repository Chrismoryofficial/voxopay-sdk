// A small Express shop: a Pay button, hosted checkout, a return page that
// checks with the API, and a webhook endpoint that fulfils the order.
//
//   npm install express
//   (cd node && npm install && npm run build)
//   VOXOPAY_SECRET_KEY=sk_test_xxx VOXOPAY_WEBHOOK_SECRET=whsec_xxx node examples/node/express-shop.mjs
import express from 'express';
import { VoxoPay, constructEvent, SignatureVerificationError } from '../../node/dist/index.js';

const voxo = new VoxoPay(process.env.VOXOPAY_SECRET_KEY);
const app = express();
const BASE = process.env.PUBLIC_URL ?? 'http://127.0.0.1:8000';

// Your database in real life.
const orders = new Map([['10482', { id: '10482', amount: 45000, currency: 'TZS', title: '2 x School uniform', status: 'unpaid' }]]);
const handledEvents = new Set();

// The webhook route reads the RAW body: register it before express.json().
app.post('/webhooks/voxopay', express.raw({ type: 'application/json' }), (req, res) => {
  let event;
  try {
    event = constructEvent(req.body, req.get('X-Voxo-Signature'), process.env.VOXOPAY_WEBHOOK_SECRET);
  } catch (error) {
    if (error instanceof SignatureVerificationError) return res.sendStatus(400);
    throw error;
  }

  if (!handledEvents.has(event.id)) {
    handledEvents.add(event.id);
    if (event.type === 'charge.succeeded') {
      const charge = event.data.charge;
      const order = orders.get(charge.metadata?.orderId);
      // Check the amount and currency you expected before fulfilling.
      if (order && order.amount === charge.amount && order.currency === charge.currency) {
        order.status = 'paid';
      }
    }
  }
  res.sendStatus(200); // answer fast; send emails from a queue
});

app.get('/', (_req, res) => {
  const order = orders.get('10482');
  res.send(`<h1>${order.title}</h1><p>${order.currency} ${order.amount.toLocaleString()}</p>
    <form method="post" action="/pay/${order.id}"><button>Pay</button></form>`);
});

app.post('/pay/:orderId', async (req, res, next) => {
  try {
    const order = orders.get(req.params.orderId);
    if (!order) return res.sendStatus(404);
    const { session } = await voxo.checkoutSessions.create(
      {
        amount: order.amount,
        currency: order.currency,
        description: order.title,
        successUrl: `${BASE}/orders/${order.id}`,
        cancelUrl: `${BASE}/`,
        metadata: { orderId: order.id },
      },
      { idempotencyKey: `checkout-${order.id}` }, // one session per order, even on a double click
    );
    order.sessionId = session.id;
    res.redirect(303, session.url);
  } catch (error) {
    next(error);
  }
});

// The payer lands here after paying. Ask the API; the redirect alone proves nothing.
app.get('/orders/:orderId', async (req, res, next) => {
  try {
    const order = orders.get(req.params.orderId);
    if (!order?.sessionId) return res.sendStatus(404);
    const { charge } = await voxo.checkoutSessions.retrieve(order.sessionId);
    res.send(charge?.status === 'SUCCEEDED' || order.status === 'paid'
      ? '<h1>Thank you, your payment is confirmed</h1>'
      : '<h1>Waiting for your payment</h1><p><a href="">Check again</a></p>');
  } catch (error) {
    next(error);
  }
});

app.listen(8000, '127.0.0.1', () => console.log(`Open ${BASE}`));
