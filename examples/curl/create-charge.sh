#!/usr/bin/env sh
# Ask a payer to approve TZS 25,000 on their phone (M-Pesa push).
#   VOXOPAY_SECRET_KEY=sk_test_xxx sh examples/curl/create-charge.sh order-10482 255700000000
set -eu
ORDER="${1:-order-10482}"
PHONE="${2:-255700000000}"

# The idempotency key is the order id: sending this twice never charges twice.
curl -sS "${VOXOPAY_BASE_URL:-https://voxopay.com}/v1/charges" \
  -H "Authorization: Bearer ${VOXOPAY_SECRET_KEY:?set VOXOPAY_SECRET_KEY}" \
  -H "Content-Type: application/json" \
  -H "Idempotency-Key: ${ORDER}" \
  -d "{
    \"amount\": 25000,
    \"currency\": \"TZS\",
    \"method\": \"MOBILE_MONEY\",
    \"network\": \"MPESA\",
    \"customer\": { \"phone\": \"${PHONE}\" },
    \"reference\": \"${ORDER}\",
    \"description\": \"Order ${ORDER}\"
  }"
echo
