// Next.js (App Router): POST /api/checkout starts a hosted checkout.
// The secret key stays on the server; the browser only gets the page address.
import VoxoPay from 'voxopay';

const voxo = new VoxoPay(process.env.VOXOPAY_SECRET_KEY!);

export async function POST(request: Request): Promise<Response> {
  const { orderId } = (await request.json()) as { orderId: string };

  // Look the price up on the server. Never trust an amount sent by the browser.
  const order = await findOrder(orderId);
  if (order === null) return Response.json({ error: 'not_found' }, { status: 404 });

  const origin = new URL(request.url).origin;
  const { session } = await voxo.checkoutSessions.create(
    {
      amount: order.amount,
      currency: order.currency,
      description: order.title,
      successUrl: `${origin}/orders/${order.id}`,
      cancelUrl: `${origin}/cart`,
      metadata: { orderId: order.id },
    },
    { idempotencyKey: `checkout-${order.id}` },
  );

  return Response.json({ url: session.url });
}

async function findOrder(id: string): Promise<{ id: string; amount: number; currency: string; title: string } | null> {
  return id === '10482' ? { id, amount: 45000, currency: 'TZS', title: '2 x School uniform' } : null; // your database
}
