"""Refund a charge. Omit the amount for a full refund.

    VOXOPAY_SECRET_KEY=sk_test_xxx python examples/python/refund.py order-10482 5000
"""

import os
import sys

from voxopay import VoxoPay

voxo = VoxoPay(os.environ["VOXOPAY_SECRET_KEY"])
charge_id = sys.argv[1] if len(sys.argv) > 1 else "order-10482"
amount = int(sys.argv[2]) if len(sys.argv) > 2 else None

result = voxo.charges.refund(charge_id, amount=amount, reason="Item out of stock",
                             idempotency_key=f"refund-{charge_id}-{amount or 'full'}")
print(f"refund {result['refund']['id']}: {result['refund']['status']}; charge now {result['charge']['status']}")
