#!/usr/bin/env sh
# Create a hosted checkout page and print its address. The payer chooses
# how to pay there (mobile money, card, ...).
#   VOXOPAY_SECRET_KEY=sk_test_xxx sh examples/curl/checkout-session.sh
set -eu
curl -sS "${VOXOPAY_BASE_URL:-https://voxopay.com}/v1/checkout-sessions" \
  -H "Authorization: Bearer ${VOXOPAY_SECRET_KEY:?set VOXOPAY_SECRET_KEY}" \
  -H "Content-Type: application/json" \
  -H "Idempotency-Key: checkout-order-10482" \
  -d '{
    "amount": "45000",
    "currency": "TZS",
    "description": "2 x School uniform",
    "successUrl": "https://your-site.example/orders/10482/thanks",
    "cancelUrl": "https://your-site.example/cart",
    "metadata": { "orderId": "10482" }
  }'
echo
