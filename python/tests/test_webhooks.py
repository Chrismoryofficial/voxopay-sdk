"""Offline tests for webhook signature verification."""

import hashlib
import hmac
import os
import sys
import unittest

sys.path.insert(0, os.path.join(os.path.dirname(__file__), "..", "src"))

from voxopay import SignatureVerificationError, construct_event, generate_test_header, verify_signature  # noqa: E402

SECRET = "whsec_test_secret"
BODY = (
    '{"id":"evt_1","type":"charge.succeeded","mode":"TEST","createdAt":"2026-01-01T00:00:00Z",'
    '"data":{"charge":{"id":"ch_1","status":"SUCCEEDED"}}}'
)
NOW = 1767225600


class WebhookTests(unittest.TestCase):
    def test_valid_signature_returns_event(self):
        signature = hmac.new(SECRET.encode(), f"{NOW}.{BODY}".encode(), hashlib.sha256).hexdigest()
        event = construct_event(BODY, f"t={NOW},v1={signature}", SECRET, now=NOW + 10)
        self.assertEqual(event["type"], "charge.succeeded")
        self.assertEqual(event["data"]["charge"]["id"], "ch_1")

    def test_bytes_body(self):
        header = generate_test_header(BODY, SECRET, NOW)
        verify_signature(BODY.encode("utf-8"), header, SECRET, now=NOW)

    def test_rejections(self):
        header = generate_test_header(BODY, SECRET, NOW)
        cases = [
            lambda: verify_signature(BODY + " ", header, SECRET, now=NOW),
            lambda: verify_signature(BODY, header, "whsec_other", now=NOW),
            lambda: verify_signature(BODY, "garbage", SECRET, now=NOW),
            lambda: verify_signature(BODY, None, SECRET, now=NOW),
            lambda: verify_signature(BODY, f"t={NOW},v1=abc", SECRET, now=NOW),
            lambda: verify_signature(BODY, header, SECRET, now=NOW + 301),
            lambda: verify_signature(BODY, header, "", now=NOW),
        ]
        for i, case in enumerate(cases):
            with self.subTest(case=i), self.assertRaises(SignatureVerificationError):
                case()

    def test_any_of_several_secrets(self):
        header = generate_test_header(BODY, "whsec_new", NOW)
        verify_signature(BODY, header, ["whsec_old", "whsec_new"], now=NOW)


if __name__ == "__main__":
    unittest.main()
