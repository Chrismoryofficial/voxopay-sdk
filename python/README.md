# voxopay (Python)

Python 3.9+ client for the VoxoPay payment gateway API. Standard library
only.

```bash
pip install "git+https://github.com/Chrismoryofficial/voxopay-sdk.git#subdirectory=python"
```

```python
import os
from voxopay import VoxoPay, ApiError

voxo = VoxoPay(
    os.environ["VOXOPAY_SECRET_KEY"],
    base_url="https://voxopay.com",  # /v1 is added for you
    # timeout=30.0, max_retries=2,
)

try:
    charge = voxo.charges.create(
        {"amount": "250000", "currency": "TZS", "method": "MOBILE_MONEY",
         "customer": {"phone": "255700000000"}, "reference": "order-10482"},
        idempotency_key="order-10482",
    )["charge"]
except ApiError as e:
    print(e.code, e.message)
```

Webhooks (pass the raw body bytes, e.g. Flask `request.get_data()`):

```python
from voxopay import construct_event, SignatureVerificationError

event = construct_event(request.get_data(), request.headers.get("X-Voxo-Signature"),
                        os.environ["VOXOPAY_WEBHOOK_SECRET"])
```

Resources: `charges`, `transfers`, `balances`, `subaccounts`,
`checkout_sessions`, `links`, `invoices`, `customers`, `bills`, `sms`, plus
`ping()`, `payment_methods()`, `gateways()`, `rates()`, `convert()`,
`event_types()` and the low-level `request()`.

Only GET requests and requests with an idempotency key are retried.

Tests: `python -m unittest discover -s tests -v` (offline).

See the [repository README](../README.md) for the full guide.
