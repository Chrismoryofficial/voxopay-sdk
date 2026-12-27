"""Webhooks in FastAPI.

    pip install fastapi uvicorn ./python
    VOXOPAY_WEBHOOK_SECRET=whsec_xxx uvicorn examples.python.fastapi_webhook:app --port 8000
"""

import os

from fastapi import FastAPI, Request, Response

from voxopay import SignatureVerificationError, construct_event

app = FastAPI()


@app.post("/webhooks/voxopay")
async def voxopay_webhook(request: Request) -> Response:
    raw_body = await request.body()  # bytes as received; do not use request.json()
    try:
        event = construct_event(raw_body, request.headers.get("x-voxo-signature"), os.environ["VOXOPAY_WEBHOOK_SECRET"])
    except SignatureVerificationError:
        return Response(status_code=400)

    # Deliveries can repeat: store event["id"] with a unique constraint and skip duplicates.
    if event["type"] == "charge.succeeded":
        charge = event["data"]["charge"]
        print("paid", charge["reference"], charge["amount"], charge["currency"])
    return Response(status_code=200)
