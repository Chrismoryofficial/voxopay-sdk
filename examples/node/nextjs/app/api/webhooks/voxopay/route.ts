// Next.js (App Router) webhook endpoint: app/api/webhooks/voxopay/route.ts
// Set VOXOPAY_WEBHOOK_SECRET in .env.local.
import { constructEvent, SignatureVerificationError } from 'voxopay';

export const runtime = 'nodejs'; // node:crypto is needed for HMAC

export async function POST(request: Request): Promise<Response> {
  const rawBody = await request.text(); // raw text, never request.json()

  let event;
  try {
    event = constructEvent(rawBody, request.headers.get('x-voxo-signature'), process.env.VOXOPAY_WEBHOOK_SECRET!);
  } catch (error) {
    if (error instanceof SignatureVerificationError) return new Response(null, { status: 400 });
    throw error;
  }

  // Deliveries can repeat: record event.id in your database and skip duplicates.
  if (event.type === 'charge.succeeded') {
    const charge = (event.data as { charge: { reference: string; amount: number; currency: string } }).charge;
    // await markOrderPaid(charge.reference, charge.amount, charge.currency);
    console.log('paid', charge.reference);
  }

  return new Response(null, { status: 200 });
}
