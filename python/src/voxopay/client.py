"""The VoxoPay API client."""

from __future__ import annotations

import json
import platform
import random
import re
import time
import urllib.error
import urllib.parse
import urllib.request
from typing import Any, Callable, Dict, List, Mapping, Optional, Tuple

from .errors import (
    ApiError,
    ConflictError,
    RateLimitError,
    ServerError,
    VoxoPayConnectionError,
    error_from_response,
)

__version__ = "0.1.0"

#: The hosted VoxoPay service.
DEFAULT_BASE_URL = "https://voxopay.com"

# (method, url, headers, body, timeout) -> (status, body text)
Transport = Callable[[str, str, Dict[str, str], Optional[bytes], float], Tuple[int, str]]

_AMOUNT_FIELDS = {"amount", "minAmount", "unitPrice", "expectedFee"}


def urllib_transport(method: str, url: str, headers: Dict[str, str], body: Optional[bytes], timeout: float) -> Tuple[int, str]:
    """The default transport: the standard library, no dependencies."""
    request = urllib.request.Request(url, data=body, headers=headers, method=method)
    try:
        with urllib.request.urlopen(request, timeout=timeout) as response:  # noqa: S310 (https URL from config)
            return response.status, response.read().decode("utf-8")
    except urllib.error.HTTPError as exc:
        return exc.code, exc.read().decode("utf-8", errors="replace")
    except (urllib.error.URLError, TimeoutError, OSError) as exc:
        reason = getattr(exc, "reason", exc)
        raise VoxoPayConnectionError(f"Could not reach VoxoPay: {reason}") from exc


def _assert_integer_amounts(value: Any, path: str = "") -> None:
    if isinstance(value, Mapping):
        for key, inner in value.items():
            here = f"{path}.{key}" if path else str(key)
            if key in _AMOUNT_FIELDS and isinstance(inner, float):
                raise TypeError(
                    f"{here} must be a string such as \"12.50\" (or an integer in the smallest unit), not {inner!r}."
                )
            if key in _AMOUNT_FIELDS and isinstance(inner, str) and not re.fullmatch(r"\d+(\.\d{1,8})?", inner):
                raise TypeError(f"{here} must be written like \"12.50\" or \"250000\", not {inner!r}.")
            _assert_integer_amounts(inner, here)
    elif isinstance(value, (list, tuple)):
        for i, item in enumerate(value):
            _assert_integer_amounts(item, f"{path}[{i}]")


def _id(value: str) -> str:
    if not value:
        raise ValueError("An id is required.")
    return urllib.parse.quote(value, safe="")


class VoxoPay:
    """A client for the VoxoPay public API.

    >>> voxo = VoxoPay(os.environ["VOXOPAY_SECRET_KEY"], base_url="https://voxopay.com")

    Only GET requests, and writes sent with an ``idempotency_key``, are ever
    retried automatically. A POST without a key is sent exactly once.
    """

    def __init__(
        self,
        api_key: str,
        *,
        base_url: str = DEFAULT_BASE_URL,
        timeout: float = 30.0,
        max_retries: int = 2,
        transport: Optional[Transport] = None,
        sleep: Optional[Callable[[float], None]] = None,
    ) -> None:
        if not (api_key.startswith("sk_test_") or api_key.startswith("sk_live_")):
            raise ValueError("Use a secret key (sk_test_... or sk_live_...). Publishable pk_ keys belong in browsers.")
        if not base_url or not re.match(r"^https?://", base_url, re.IGNORECASE):
            raise ValueError(f"base_url must be an http(s) address, for example {DEFAULT_BASE_URL}.")

        self._api_key = api_key
        self.base_url = re.sub(r"/v1$", "", base_url.rstrip("/"))
        self.timeout = timeout
        self.max_retries = max(0, max_retries)
        self._transport: Transport = transport or urllib_transport
        self._sleep = sleep or time.sleep

        self.charges = Charges(self)
        self.transfers = Transfers(self)
        self.balances = Balances(self)
        self.subaccounts = Subaccounts(self)
        self.checkout_sessions = CheckoutSessions(self)
        self.links = Links(self)
        self.invoices = Invoices(self)
        self.customers = Customers(self)
        self.bills = Bills(self)
        self.sms = Sms(self)

    @property
    def is_test_mode(self) -> bool:
        """True for an sk_test_ key: nothing it does moves real money."""
        return self._api_key.startswith("sk_test_")

    # ── reference data ───────────────────────────────────────────────────

    def ping(self) -> Dict[str, Any]:
        """GET /v1/ping: confirms the key, and says which business and mode."""
        return self.request("GET", "/ping")

    def payment_methods(self, country: Optional[str] = None) -> Dict[str, Any]:
        """GET /v1/methods: what can be charged right now, per currency."""
        return self.request("GET", "/methods", query={"country": country})

    def gateways(self) -> Dict[str, Any]:
        """GET /v1/gateways: the ids a charge may name in ``gateway``."""
        return self.request("GET", "/gateways")

    def rates(self) -> Dict[str, Any]:
        """GET /v1/rates: stored exchange rates (units per 1 USD)."""
        return self.request("GET", "/rates")

    def convert(self, amount: Any, from_currency: str, to_currency: str) -> Dict[str, Any]:
        """POST /v1/convert: converts at the platform's rates. Read-only."""
        return self.request("POST", "/convert", body={"amount": amount, "from": from_currency, "to": to_currency})

    def event_types(self) -> Dict[str, Any]:
        """GET /v1/events: webhook event types and the signing scheme."""
        return self.request("GET", "/events")

    # ── transport ────────────────────────────────────────────────────────

    def request(
        self,
        method: str,
        path: str,
        *,
        query: Optional[Mapping[str, Any]] = None,
        body: Optional[Mapping[str, Any]] = None,
        idempotency_key: Optional[str] = None,
    ) -> Dict[str, Any]:
        """Send a request to ``/v1{path}`` and return the parsed JSON."""
        method = method.upper()
        if body is not None:
            _assert_integer_amounts(body)

        url = f"{self.base_url}/v1{path}"
        if query:
            pairs = [(k, str(v).lower() if isinstance(v, bool) else str(v)) for k, v in query.items() if v not in (None, "")]
            if pairs:
                url += "?" + urllib.parse.urlencode(pairs)

        headers = {
            "Authorization": f"Bearer {self._api_key}",
            "Accept": "application/json",
            "User-Agent": f"voxopay-python/{__version__} Python/{platform.python_version()}",
        }
        payload: Optional[bytes] = None
        if body is not None:
            headers["Content-Type"] = "application/json"
            payload = json.dumps(body, separators=(",", ":"), ensure_ascii=False).encode("utf-8")
        if idempotency_key is not None:
            if not idempotency_key or len(idempotency_key) > 120:
                raise ValueError("An idempotency key must be 1 to 120 characters.")
            headers["Idempotency-Key"] = idempotency_key

        # The rule that prevents duplicate charges: only a GET, or a write the
        # server can deduplicate by its Idempotency-Key, is ever retried.
        retryable = method == "GET" or idempotency_key is not None
        attempt = 0

        while True:
            can_retry = retryable and attempt < self.max_retries
            try:
                status, text = self._transport(method, url, dict(headers), payload, self.timeout)
            except VoxoPayConnectionError as exc:
                if can_retry:
                    self._sleep(self._backoff(attempt, None))
                    attempt += 1
                    continue
                if method != "GET":
                    raise VoxoPayConnectionError(
                        f"{exc} The outcome of this {method} is unknown; retry it only with the same idempotency key."
                    ) from exc
                raise

            if 200 <= status < 300:
                if not text:
                    return {}
                try:
                    data = json.loads(text)
                except ValueError as exc:
                    raise ApiError("VoxoPay returned a response that is not JSON.", status=status,
                                   code="invalid_response", raw_body=text) from exc
                return data if isinstance(data, dict) else {"data": data}

            error = error_from_response(status, text)
            if can_retry and _should_retry(error):
                retry_after = error.retry_after if isinstance(error, RateLimitError) else None
                self._sleep(self._backoff(attempt, retry_after))
                attempt += 1
                continue
            raise error

    @staticmethod
    def _backoff(attempt: int, retry_after: Optional[float]) -> float:
        if retry_after is not None and retry_after > 0:
            return float(min(retry_after, 60))
        base = min(0.5 * (2 ** attempt), 8.0)
        return base / 2 + random.random() * (base / 2)


def _should_retry(error: ApiError) -> bool:
    return (
        isinstance(error, (ServerError, RateLimitError))
        or (isinstance(error, ConflictError) and error.code == "idempotency_in_progress")
    )


# ── resources ────────────────────────────────────────────────────────────


class _Resource:
    def __init__(self, client: VoxoPay) -> None:
        self._client = client


class Charges(_Resource):
    """/v1/charges: taking payments, and refunding them."""

    def create(self, params: Mapping[str, Any], *, idempotency_key: Optional[str] = None) -> Dict[str, Any]:
        """POST /v1/charges -> ``{"charge": {...}}``.

        A new charge is usually PENDING. Do not fulfil until ``charge.succeeded``
        arrives or :meth:`retrieve` says SUCCEEDED.
        """
        return self._client.request("POST", "/charges", body=params, idempotency_key=idempotency_key)

    def retrieve(self, charge_id: str) -> Dict[str, Any]:
        """By charge id, or by your own reference."""
        return self._client.request("GET", f"/charges/{_id(charge_id)}")

    def list(self, **params: Any) -> Dict[str, Any]:
        """Filters: status, method, currency, customerId, from, to, page, perPage."""
        return self._client.request("GET", "/charges", query=params)

    def sync(self, charge_id: str) -> Dict[str, Any]:
        """Ask the provider again, for a missed webhook or while on localhost."""
        return self._client.request("POST", f"/charges/{_id(charge_id)}/sync", body={})

    def refund(self, charge_id: str, *, amount: Any = None, reason: Optional[str] = None,
               idempotency_key: Optional[str] = None) -> Dict[str, Any]:
        """Omit amount for a full refund. -> ``{"refund": ..., "charge": ...}``."""
        body: Dict[str, Any] = {}
        if amount is not None:
            body["amount"] = amount
        if reason is not None:
            body["reason"] = reason
        return self._client.request("POST", f"/charges/{_id(charge_id)}/refunds", body=body,
                                    idempotency_key=idempotency_key)

    def list_refunds(self, charge_id: str) -> Dict[str, Any]:
        return self._client.request("GET", f"/charges/{_id(charge_id)}/refunds")


class Transfers(_Resource):
    """/v1/transfers: payouts from your balance."""

    def create(self, params: Mapping[str, Any], *, idempotency_key: Optional[str] = None) -> Dict[str, Any]:
        """Always pass an idempotency key keyed on the withdrawal in your own system."""
        return self._client.request("POST", "/transfers", body=params, idempotency_key=idempotency_key)

    def retrieve(self, transfer_id: str) -> Dict[str, Any]:
        return self._client.request("GET", f"/transfers/{_id(transfer_id)}")

    def list(self, **params: Any) -> Dict[str, Any]:
        """Filters: status, page, perPage."""
        return self._client.request("GET", "/transfers", query=params)

    def quote(self, *, amount: Any, currency: str, method: str) -> Dict[str, Any]:
        """Prices a payout without creating it."""
        return self._client.request("POST", "/transfers/quote",
                                    body={"amount": amount, "currency": currency, "method": method})


class Balances(_Resource):
    """/v1/balances and /v1/ledger."""

    def list(self) -> Dict[str, Any]:
        return self._client.request("GET", "/balances")

    def ledger(self, **params: Any) -> Dict[str, Any]:
        """Filters: currency, page, perPage."""
        return self._client.request("GET", "/ledger", query=params)


class Subaccounts(_Resource):
    """/v1/subaccounts: split payments with a partner."""

    def list(self) -> Dict[str, Any]:
        return self._client.request("GET", "/subaccounts")

    def create(self, params: Mapping[str, Any], *, idempotency_key: Optional[str] = None) -> Dict[str, Any]:
        """Fields: name, currency, sharePercent, code, settlementType, settlementDetails."""
        return self._client.request("POST", "/subaccounts", body=params, idempotency_key=idempotency_key)

    def settle(self, subaccount_id: str, *, idempotency_key: Optional[str] = None) -> Dict[str, Any]:
        return self._client.request("POST", f"/subaccounts/{_id(subaccount_id)}/settle", body={},
                                    idempotency_key=idempotency_key)


class CheckoutSessions(_Resource):
    """/v1/checkout-sessions: a hosted payment page."""

    def create(self, params: Mapping[str, Any], *, idempotency_key: Optional[str] = None) -> Dict[str, Any]:
        """Send the payer to ``session["url"]``; fulfil on the webhook, not the return."""
        return self._client.request("POST", "/checkout-sessions", body=params, idempotency_key=idempotency_key)

    def retrieve(self, session_id: str) -> Dict[str, Any]:
        return self._client.request("GET", f"/checkout-sessions/{_id(session_id)}")


class Links(_Resource):
    """/v1/links: reusable payment links."""

    def create(self, params: Mapping[str, Any], *, idempotency_key: Optional[str] = None) -> Dict[str, Any]:
        """Fields: title, currency, amount, minAmount, description, slug, methods, singleUse, redirectUrl."""
        return self._client.request("POST", "/links", body=params, idempotency_key=idempotency_key)

    def retrieve(self, link_id: str) -> Dict[str, Any]:
        """By id or slug."""
        return self._client.request("GET", f"/links/{_id(link_id)}")

    def list(self, **params: Any) -> Dict[str, Any]:
        return self._client.request("GET", "/links", query=params)

    def deactivate(self, link_id: str) -> Dict[str, Any]:
        return self._client.request("POST", f"/links/{_id(link_id)}/deactivate", body={})


class Invoices(_Resource):
    """/v1/invoices."""

    def create(self, params: Mapping[str, Any], *, idempotency_key: Optional[str] = None) -> Dict[str, Any]:
        """Fields: currency, customer{email,name,address}, items[{description,quantity,unitPrice}],
        taxPercent (18 = 18%), dueDate, notes, send."""
        return self._client.request("POST", "/invoices", body=params, idempotency_key=idempotency_key)

    def retrieve(self, invoice_id: str) -> Dict[str, Any]:
        """By id or invoice number."""
        return self._client.request("GET", f"/invoices/{_id(invoice_id)}")

    def list(self, **params: Any) -> Dict[str, Any]:
        """Filters: status, page, perPage."""
        return self._client.request("GET", "/invoices", query=params)

    def send(self, invoice_id: str) -> Dict[str, Any]:
        return self._client.request("POST", f"/invoices/{_id(invoice_id)}/send", body={})


class Customers(_Resource):
    """/v1/customers."""

    def create(self, params: Mapping[str, Any], *, idempotency_key: Optional[str] = None) -> Dict[str, Any]:
        """Fields: email (required), name, phone, metadata."""
        return self._client.request("POST", "/customers", body=params, idempotency_key=idempotency_key)

    def retrieve(self, customer_id: str) -> Dict[str, Any]:
        return self._client.request("GET", f"/customers/{_id(customer_id)}")

    def list(self, **params: Any) -> Dict[str, Any]:
        """Filters: email, page, perPage."""
        return self._client.request("GET", "/customers", query=params)


class Bills(_Resource):
    """/v1/bills: pay billers from your balance. Live keys only."""

    def billers(self, **params: Any) -> Dict[str, Any]:
        """Filters: category, country, q."""
        return self._client.request("GET", "/bills/billers", query=params)

    def biller(self, biller_id: str) -> Dict[str, Any]:
        return self._client.request("GET", f"/bills/billers/{_id(biller_id)}")

    def quote(self, biller_id: str, amount: Any) -> Dict[str, Any]:
        return self._client.request("POST", "/bills/quote", body={"billerId": biller_id, "amount": amount})

    def lookup(self, biller_id: str, details: Mapping[str, str]) -> Dict[str, Any]:
        return self._client.request("POST", "/bills/lookup", body={"billerId": biller_id, "details": dict(details)})

    def pay(self, params: Mapping[str, Any], *, idempotency_key: str) -> Dict[str, Any]:
        """The API refuses a bill payment without an idempotency key, so it is required here."""
        if not idempotency_key:
            raise ValueError("bills.pay needs an idempotency_key.")
        return self._client.request("POST", "/bills/payments", body=params, idempotency_key=idempotency_key)

    def payment(self, payment_id: str) -> Dict[str, Any]:
        return self._client.request("GET", f"/bills/payments/{_id(payment_id)}")

    def payments(self, **params: Any) -> Dict[str, Any]:
        """Filters: status, billerId, page, perPage."""
        return self._client.request("GET", "/bills/payments", query=params)


class Sms(_Resource):
    """/v1/sms: sender IDs and bulk SMS. Live keys only."""

    def sender_id_fee(self) -> Dict[str, Any]:
        return self._client.request("GET", "/sms/sender-ids/fee")

    def sender_ids(self) -> Dict[str, Any]:
        return self._client.request("GET", "/sms/sender-ids")

    def sender_id(self, request_id: str) -> Dict[str, Any]:
        return self._client.request("GET", f"/sms/sender-ids/{_id(request_id)}")

    def request_sender_id(self, params: Mapping[str, Any], *, idempotency_key: Optional[str] = None) -> Dict[str, Any]:
        """Fields: senderId, justification, expectedFee."""
        return self._client.request("POST", "/sms/sender-ids", body=params, idempotency_key=idempotency_key)

    def credits(self) -> Dict[str, Any]:
        return self._client.request("GET", "/sms/credits")

    def quote(self, body: str) -> Dict[str, Any]:
        return self._client.request("POST", "/sms/quote", body={"body": body})

    def send(self, sender_id: str, recipients: List[str], body: str, *,
             idempotency_key: Optional[str] = None) -> Dict[str, Any]:
        """One message to up to 1,000 numbers."""
        return self._client.request("POST", "/sms/messages",
                                    body={"senderId": sender_id, "recipients": list(recipients), "body": body},
                                    idempotency_key=idempotency_key)
