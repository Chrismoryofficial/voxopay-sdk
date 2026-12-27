#!/usr/bin/env sh
# Check a webhook signature by hand, with openssl. Handy when debugging.
#   sh examples/curl/verify-webhook.sh body.json 't=...,v1=...' whsec_xxx
# With no arguments it checks the repository's shared test vector.
set -eu
if [ $# -eq 0 ]; then
  BODY='{"id":"evt_test_1","type":"charge.succeeded","data":{"charge":{"id":"txn_test_1","status":"SUCCEEDED"}}}'
  HEADER='t=1767000000,v1=5df6452ff38bf57979834f3c4b0f07c0d70f3ad84a13b68a0af252ebedb50080'
  SECRET='whsec_test_vector'
else
  BODY="$(cat "$1")"; HEADER="$2"; SECRET="$3"
fi

T="$(printf '%s' "$HEADER" | tr ',' '\n' | sed -n 's/^t=//p')"
GIVEN="$(printf '%s' "$HEADER" | tr ',' '\n' | sed -n 's/^v1=//p')"
EXPECTED="$(printf '%s.%s' "$T" "$BODY" | openssl dgst -sha256 -hmac "$SECRET" | sed 's/^.*= //')"

if [ "$EXPECTED" = "$GIVEN" ]; then echo "signature OK (timestamp $T)"; else echo "signature does NOT match" >&2; exit 1; fi
