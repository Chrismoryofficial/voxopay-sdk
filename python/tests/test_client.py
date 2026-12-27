"""Offline tests for the client. Every HTTP call goes to FakeTransport."""

import json
import os
import sys
import unittest

sys.path.insert(0, os.path.join(os.path.dirname(__file__), "..", "src"))

from voxopay import (  # noqa: E402
    ConflictError,
    InvalidRequestError,
    NotFoundError,
    PermissionDeniedError,
    RateLimitError,
    ServerError,
    VoxoPay,
    VoxoPayConnectionError,
)


class FakeTransport:
    def __init__(self, queue):
        self.queue = list(queue)
        self.requests = []

    def __call__(self, method, url, headers, body, timeout):
        self.requests.append({"method": method, "url": url, "headers": headers, "body": body})
        if not self.queue:
            raise AssertionError("FakeTransport: nothing queued")
        nxt = self.queue.pop(0)
        if isinstance(nxt, Exception):
            raise nxt
        status, payload = nxt
        return status, payload if isinstance(payload, str) else json.dumps(payload)


def err(status, code, details=None):
    error = {"code": code, "message": code}
    if details is not None:
        error["details"] = details
    return status, {"error": error}


def make(queue, max_retries=2):
    transport = FakeTransport(queue)
    slept = []
    client = VoxoPay("sk_test_xxx", base_url="https://voxopay.test/", transport=transport,
                     max_retries=max_retries, sleep=slept.append)
    return client, transport, slept


class ClientTests(unittest.TestCase):
    def test_rejects_publishable_key_and_missing_base_url(self):
        with self.assertRaises(ValueError):
            VoxoPay("pk_test_xxx", base_url="https://voxopay.test")
        with self.assertRaises(ValueError):
            VoxoPay("sk_test_xxx", base_url="")
        self.assertEqual(VoxoPay("sk_test_xxx").base_url, "https://voxopay.com")

    def test_create_charge_sends_auth_json_and_idempotency_key(self):
        client, t, _ = make([(201, {"charge": {"id": "ch_1", "status": "PENDING"}})])
        res = client.charges.create(
            {"amount": 250000, "currency": "TZS", "method": "MOBILE_MONEY", "customer": {"phone": "255700000000"}},
            idempotency_key="order-1",
        )
        self.assertEqual(res["charge"]["status"], "PENDING")
        req = t.requests[0]
        self.assertEqual(req["method"], "POST")
        self.assertEqual(req["url"], "https://voxopay.test/v1/charges")
        self.assertEqual(req["headers"]["Authorization"], "Bearer sk_test_xxx")
        self.assertEqual(req["headers"]["Idempotency-Key"], "order-1")
        self.assertEqual(req["headers"]["Content-Type"], "application/json")
        self.assertEqual(json.loads(req["body"])["amount"], 250000)

    def test_base_url_may_end_in_v1(self):
        t = FakeTransport([(200, {"ok": True})])
        VoxoPay("sk_test_xxx", base_url="https://voxopay.test/v1", transport=t).ping()
        self.assertEqual(t.requests[0]["url"], "https://voxopay.test/v1/ping")

    def test_string_amount_is_sent_unchanged(self):
        client, t, _ = make([(201, {"charge": {"id": "ch_1"}})])
        client.charges.create({"amount": "12.50", "currency": "USD", "method": "CARD"}, idempotency_key="order-12")
        self.assertEqual(json.loads(t.requests[0]["body"])["amount"], "12.50")

    def test_badly_written_amount_string_is_refused(self):
        client, t, _ = make([])
        with self.assertRaises(TypeError):
            client.charges.create({"amount": "12,50", "currency": "USD", "method": "CARD"})
        self.assertEqual(t.requests, [])

    def test_float_amount_is_refused_before_sending(self):
        client, t, _ = make([])
        with self.assertRaises(TypeError):
            client.charges.create({"amount": 12.5, "currency": "USD", "method": "CARD"})
        self.assertEqual(t.requests, [])

    def test_charge_without_key_is_never_retried_on_5xx(self):
        client, t, _ = make([err(503, "service_unavailable"), (201, {})])
        with self.assertRaises(ServerError):
            client.charges.create({"amount": 1000, "currency": "USD", "method": "CARD"})
        self.assertEqual(len(t.requests), 1)

    def test_charge_without_key_is_never_retried_on_network_error(self):
        client, t, _ = make([VoxoPayConnectionError("timeout"), (201, {})])
        with self.assertRaises(VoxoPayConnectionError) as ctx:
            client.charges.create({"amount": 1000, "currency": "USD", "method": "CARD"})
        self.assertIn("idempotency key", str(ctx.exception))
        self.assertEqual(len(t.requests), 1)

    def test_keyed_charge_is_retried_with_same_key_and_body(self):
        client, t, _ = make([
            VoxoPayConnectionError("timeout"),
            err(500, "server_error"),
            (201, {"charge": {"id": "ch_1"}}),
        ])
        res = client.charges.create({"amount": 1000, "currency": "USD", "method": "CARD"}, idempotency_key="order-9")
        self.assertEqual(res["charge"]["id"], "ch_1")
        self.assertEqual(len(t.requests), 3)
        for req in t.requests:
            self.assertEqual(req["headers"]["Idempotency-Key"], "order-9")
            self.assertEqual(req["body"], t.requests[0]["body"])

    def test_get_is_retried_on_429_and_5xx(self):
        client, t, slept = make([
            err(429, "rate_limited", {"retryAfter": 2}),
            err(502, "bad_gateway"),
            (200, {"charge": {"id": "ch_1"}}),
        ])
        self.assertEqual(client.charges.retrieve("ch_1")["charge"]["id"], "ch_1")
        self.assertEqual(len(t.requests), 3)
        self.assertEqual(slept[0], 2.0)

        client2, t2, _ = make([err(503, "x")] * 5, max_retries=2)
        with self.assertRaises(ServerError):
            client2.balances.list()
        self.assertEqual(len(t2.requests), 3)

    def test_4xx_is_not_retried_and_exposes_details(self):
        client, t, _ = make([err(422, "country_mismatch", {"country": "TZ"})])
        with self.assertRaises(InvalidRequestError) as ctx:
            client.charges.create(
                {"amount": 1000, "currency": "TZS", "method": "MOBILE_MONEY",
                 "customer": {"phone": "254700000000"}, "country": "TZ"},
                idempotency_key="order-2",
            )
        self.assertEqual(ctx.exception.code, "country_mismatch")
        self.assertEqual(ctx.exception.status, 422)
        self.assertEqual(ctx.exception.details, {"country": "TZ"})
        self.assertEqual(len(t.requests), 1)

    def test_status_codes_map_to_exception_classes(self):
        client, _, _ = make([
            err(403, "scope_missing"),
            err(404, "not_found"),
            err(409, "idempotency_key_reused"),
            err(429, "rate_limited", {"retryAfter": 7}),
        ], max_retries=0)
        with self.assertRaises(PermissionDeniedError):
            client.transfers.list()
        with self.assertRaises(NotFoundError):
            client.charges.retrieve("nope")
        with self.assertRaises(ConflictError):
            client.charges.refund("ch_1", idempotency_key="k")
        with self.assertRaises(RateLimitError) as ctx:
            client.customers.list()
        self.assertEqual(ctx.exception.retry_after, 7.0)

    def test_query_strings_and_id_encoding(self):
        client, t, _ = make([(200, {"data": [], "meta": {}}), (200, {"charge": {}})])
        client.charges.list(status="SUCCEEDED", perPage=50, customerId=None)
        self.assertEqual(t.requests[0]["url"], "https://voxopay.test/v1/charges?status=SUCCEEDED&perPage=50")
        client.charges.retrieve("order 1/2")
        self.assertEqual(t.requests[1]["url"], "https://voxopay.test/v1/charges/order%201%2F2")

    def test_bills_pay_requires_idempotency_key(self):
        client, _, _ = make([])
        with self.assertRaises(ValueError):
            client.bills.pay({"billerId": "b", "amount": 1000, "details": {}}, idempotency_key="")

    def test_remaining_endpoints(self):
        cases = [
            ("GET", "/v1/methods?country=KE", lambda c: c.payment_methods("KE")),
            ("GET", "/v1/gateways", lambda c: c.gateways()),
            ("GET", "/v1/rates", lambda c: c.rates()),
            ("POST", "/v1/convert", lambda c: c.convert(1000, "USD", "TZS")),
            ("GET", "/v1/events", lambda c: c.event_types()),
            ("POST", "/v1/charges/ch_1/sync", lambda c: c.charges.sync("ch_1")),
            ("GET", "/v1/charges/ch_1/refunds", lambda c: c.charges.list_refunds("ch_1")),
            ("POST", "/v1/transfers", lambda c: c.transfers.create(
                {"amount": 1, "currency": "TZS", "method": "MOBILE_MONEY", "destination": {}}, idempotency_key="w-1")),
            ("POST", "/v1/transfers/quote", lambda c: c.transfers.quote(amount=1, currency="TZS", method="MOBILE_MONEY")),
            ("GET", "/v1/transfers/tr_1", lambda c: c.transfers.retrieve("tr_1")),
            ("GET", "/v1/ledger?currency=TZS", lambda c: c.balances.ledger(currency="TZS")),
            ("POST", "/v1/subaccounts/sub_1/settle", lambda c: c.subaccounts.settle("sub_1")),
            ("POST", "/v1/checkout-sessions", lambda c: c.checkout_sessions.create({"amount": 4999, "currency": "USD"})),
            ("GET", "/v1/checkout-sessions/cs_1", lambda c: c.checkout_sessions.retrieve("cs_1")),
            ("POST", "/v1/links/l_1/deactivate", lambda c: c.links.deactivate("l_1")),
            ("POST", "/v1/invoices/in_1/send", lambda c: c.invoices.send("in_1")),
            ("GET", "/v1/customers/cus_1", lambda c: c.customers.retrieve("cus_1")),
            ("GET", "/v1/bills/billers?category=electricity", lambda c: c.bills.billers(category="electricity")),
            ("POST", "/v1/bills/payments", lambda c: c.bills.pay(
                {"billerId": "b", "amount": 20000, "details": {}}, idempotency_key="bill-1")),
            ("POST", "/v1/sms/messages", lambda c: c.sms.send("SHOP", ["255700000000"], "Hi")),
            ("GET", "/v1/sms/credits", lambda c: c.sms.credits()),
        ]
        for method, path, call in cases:
            with self.subTest(path=path):
                client, t, _ = make([(200, {})])
                call(client)
                self.assertEqual(t.requests[0]["method"], method)
                self.assertEqual(t.requests[0]["url"], "https://voxopay.test" + path)


if __name__ == "__main__":
    unittest.main()
