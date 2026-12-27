"""Create a mobile-money charge, then check its status.

    pip install ./python
    VOXOPAY_SECRET_KEY=sk_test_xxx VOXOPAY_BASE_URL=https://voxopay.com python examples/python/create_charge.py
"""

import os
import sys

from voxopay import ApiError, VoxoPay

voxo = VoxoPay(os.environ["VOXOPAY_SECRET_KEY"], base_url=os.environ.get("VOXOPAY_BASE_URL", "https://voxopay.com"))
order_id = f"order-{sys.argv[1] if len(sys.argv) > 1 else '10482'}"

try:
    charge = voxo.charges.create(
        {
            "amount": 250000,  # TZS has no minor unit: this is TZS 250,000
            "currency": "TZS",
            "method": "MOBILE_MONEY",
            "customer": {"phone": "255700000000"},  # international form, no plus
            "network": "MPESA",
            "reference": order_id,
            "description": f"Order {order_id}",
            "metadata": {"order_id": order_id},
        },
        idempotency_key=order_id,  # stable per order, so a retry cannot charge twice
    )["charge"]
except ApiError as e:
    sys.exit(f"Refused: {e.code} ({e.message})")

print(f"Charge {charge['id']} is {charge['status']}")
action = charge.get("nextAction") or {}
if action.get("type") == "redirect":
    print(f"Send the payer to: {action['url']}")
elif action.get("text"):
    print(f"Tell the payer: {action['text']}")

# PENDING is not paid. Fulfil on the charge.succeeded webhook, or poll:
print("Now:", voxo.charges.retrieve(charge["id"])["charge"]["status"])
