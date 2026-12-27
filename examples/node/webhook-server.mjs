// A webhook receiver using only node:http.
//
//   VOXOPAY_WEBHOOK_SECRET=whsec_xxx node examples/node/webhook-server.mjs
import { createServer } from 'node:http';
import { constructEvent, SignatureVerificationError } from '../../node/dist/index.js';

const secret = process.env.VOXOPAY_WEBHOOK_SECRET ?? '';
const seen = new Set(); // use your database in production

createServer((req, res) => {
  if (req.method !== 'POST' || req.url !== '/webhooks/voxopay') {
    res.writeHead(404).end();
    return;
  }

  const chunks = [];
  req.on('data', (chunk) => chunks.push(chunk));
  req.on('end', () => {
    const rawBody = Buffer.concat(chunks); // the raw bytes, never re-serialised JSON
    let event;
    try {
      event = constructEvent(rawBody, req.headers['x-voxo-signature'], secret);
    } catch (error) {
      if (error instanceof SignatureVerificationError) {
        res.writeHead(400).end();
        return;
      }
      throw error;
    }

    // Deliveries can repeat; deduplicate on the event id.
    if (!seen.has(event.id)) {
      seen.add(event.id);
      if (event.type === 'charge.succeeded') {
        // markOrderPaid(event.data.charge.reference)
        console.log('paid', event.data.charge.id);
      }
    }

    // Answer 2xx quickly; do slow work afterwards.
    res.writeHead(200).end();
  });
}).listen(8000, '127.0.0.1', () => console.log('Listening on http://127.0.0.1:8000/webhooks/voxopay'));
