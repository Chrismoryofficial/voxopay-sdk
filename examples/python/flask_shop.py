"""A small Flask shop: Pay button, hosted checkout, a return page that checks
with the API, and a webhook endpoint that fulfils the order.

    pip install flask ./python
    VOXOPAY_SECRET_KEY=sk_test_xxx VOXOPAY_WEBHOOK_SECRET=whsec_xxx python examples/python/flask_shop.py
"""

import os

from flask import Flask, abort, redirect, request

from voxopay import SignatureVerificationError, VoxoPay, construct_event

app = Flask(__name__)
voxo = VoxoPay(os.environ["VOXOPAY_SECRET_KEY"])
BASE = os.environ.get("PUBLIC_URL", "http://127.0.0.1:8000")

# Your database in real life.
ORDERS = {"10482": {"id": "10482", "amount": 45000, "currency": "TZS", "title": "2 x School uniform", "status": "unpaid"}}
HANDLED_EVENTS = set()


@app.get("/")
def home():
    order = ORDERS["10482"]
    return (f"<h1>{order['title']}</h1><p>{order['currency']} {order['amount']:,}</p>"
            f"<form method='post' action='/pay/{order['id']}'><button>Pay</button></form>")


@app.post("/pay/<order_id>")
def pay(order_id):
    order = ORDERS.get(order_id) or abort(404)
    session = voxo.checkout_sessions.create(
        {
            "amount": order["amount"],
            "currency": order["currency"],
            "description": order["title"],
            "successUrl": f"{BASE}/orders/{order_id}",
            "cancelUrl": f"{BASE}/",
            "metadata": {"orderId": order_id},
        },
        idempotency_key=f"checkout-{order_id}",  # one session per order, even on a double click
    )["session"]
    order["session_id"] = session["id"]
    return redirect(session["url"], code=303)


@app.get("/orders/<order_id>")
def order_page(order_id):
    order = ORDERS.get(order_id) or abort(404)
    if "session_id" not in order:
        abort(404)
    charge = voxo.checkout_sessions.retrieve(order["session_id"])["charge"]  # ask the API, not the redirect
    if (charge and charge["status"] == "SUCCEEDED") or order["status"] == "paid":
        return "<h1>Thank you, your payment is confirmed</h1>"
    return "<h1>Waiting for your payment</h1><p><a href=''>Check again</a></p>"


@app.post("/webhooks/voxopay")
def webhook():
    try:
        event = construct_event(request.get_data(), request.headers.get("X-Voxo-Signature"),
                                os.environ["VOXOPAY_WEBHOOK_SECRET"])
    except SignatureVerificationError:
        return "", 400

    if event["id"] not in HANDLED_EVENTS:  # deliveries can repeat
        HANDLED_EVENTS.add(event["id"])
        if event["type"] == "charge.succeeded":
            charge = event["data"]["charge"]
            order = ORDERS.get((charge.get("metadata") or {}).get("orderId"))
            if order and order["amount"] == charge["amount"] and order["currency"] == charge["currency"]:
                order["status"] = "paid"
    return "", 200


if __name__ == "__main__":
    app.run(host="127.0.0.1", port=8000)
