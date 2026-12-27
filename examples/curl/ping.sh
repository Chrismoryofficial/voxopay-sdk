#!/usr/bin/env sh
# Check your key and see which mode (test or live) it is for.
#   VOXOPAY_SECRET_KEY=sk_test_xxx sh examples/curl/ping.sh
set -eu
curl -sS "${VOXOPAY_BASE_URL:-https://voxopay.com}/v1/ping" \
  -H "Authorization: Bearer ${VOXOPAY_SECRET_KEY:?set VOXOPAY_SECRET_KEY}"
echo
