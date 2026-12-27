"""Pay out to a mobile money wallet: quote, then send with an idempotency key.

    VOXOPAY_SECRET_KEY=sk_test_xxx python examples/python/payout.py
"""

import os
import sys

from voxopay import ApiError, VoxoPay

voxo = VoxoPay(os.environ["VOXOPAY_SECRET_KEY"])

quote = voxo.transfers.quote(amount="50000", currency="TZS", method="MOBILE_MONEY")
print(f"fee {quote['fee']}, total {quote['total']}, available {quote['available']}")
if not quote["sufficient"]:
    sys.exit("Not enough balance for this payout.")

try:
    transfer = voxo.transfers.create(
        {
            "amount": "50000",
            "currency": "TZS",
            "method": "MOBILE_MONEY",
            "destination": {"phone": "255700000000", "network": "MPESA"},
            "narration": "Supplier payment, invoice 311",
            "reference": "payout-311",
        },
        idempotency_key="payout-311",  # a retry after a timeout cannot pay twice
    )["transfer"]
except ApiError as error:
    sys.exit(f"Refused: {error.code} ({error})")

print(f"transfer {transfer['id']} is {transfer['status']}")  # the final status arrives by webhook
