"""Verify VoxoPay webhook deliveries.

Every delivery carries::

    X-Voxo-Signature: t=<unix seconds>,v1=<hex HMAC-SHA256 of "<t>.<raw body>">

signed with your endpoint's signing secret (or, for a charge created with a
``callbackUrl``, your callback signing secret). Always pass the raw request
body exactly as received; re-encoded JSON will not verify.
"""

from __future__ import annotations

import hashlib
import hmac
import json
import time
from typing import Any, Dict, Iterable, Optional, Union

from .errors import SignatureVerificationError

SIGNATURE_HEADER = "X-Voxo-Signature"
EVENT_ID_HEADER = "X-Voxo-Event-Id"
DEFAULT_TOLERANCE = 300

Body = Union[str, bytes, bytearray]
Secrets = Union[str, Iterable[str]]


def _as_bytes(body: Body) -> bytes:
    return body.encode("utf-8") if isinstance(body, str) else bytes(body)


def compute_signature(timestamp: int, raw_body: Body, secret: str) -> str:
    """The hex HMAC-SHA256 of ``"<timestamp>.<raw body>"``."""
    message = str(timestamp).encode("ascii") + b"." + _as_bytes(raw_body)
    return hmac.new(secret.encode("utf-8"), message, hashlib.sha256).hexdigest()


def verify_signature(
    raw_body: Body,
    signature_header: Optional[str],
    secrets: Secrets,
    *,
    tolerance: int = DEFAULT_TOLERANCE,
    now: Optional[int] = None,
) -> None:
    """Raise SignatureVerificationError unless the header matches the body."""
    if not signature_header or not signature_header.strip():
        raise SignatureVerificationError("The X-Voxo-Signature header is missing.")

    timestamp: Optional[int] = None
    signatures = []
    for part in signature_header.split(","):
        key, sep, value = part.strip().partition("=")
        if not sep:
            continue
        if key == "t" and value.isdigit():
            timestamp = int(value)
        elif key == "v1" and value:
            signatures.append(value.lower())

    if timestamp is None or not signatures:
        raise SignatureVerificationError("The X-Voxo-Signature header is malformed.")

    secret_list = [secrets] if isinstance(secrets, str) else list(secrets)
    secret_list = [s for s in secret_list if s]
    if not secret_list:
        raise SignatureVerificationError("No webhook signing secret was configured.")

    matched = False
    for secret in secret_list:
        expected = compute_signature(timestamp, raw_body, secret)
        for signature in signatures:
            # Constant-time comparison; never use == for signatures.
            if hmac.compare_digest(expected, signature):
                matched = True

    if not matched:
        raise SignatureVerificationError("The webhook signature does not match.")

    current = int(time.time()) if now is None else now
    if tolerance > 0 and abs(current - timestamp) > tolerance:
        raise SignatureVerificationError("The webhook timestamp is outside the allowed window.")


def construct_event(
    raw_body: Body,
    signature_header: Optional[str],
    secrets: Secrets,
    *,
    tolerance: int = DEFAULT_TOLERANCE,
    now: Optional[int] = None,
) -> Dict[str, Any]:
    """Verify, then parse: ``{"id", "type", "mode", "createdAt", "data"}``."""
    verify_signature(raw_body, signature_header, secrets, tolerance=tolerance, now=now)
    try:
        event = json.loads(_as_bytes(raw_body).decode("utf-8"))
    except ValueError as exc:
        raise SignatureVerificationError("The webhook body is not valid JSON.") from exc
    if not isinstance(event, dict):
        raise SignatureVerificationError("The webhook body is not a JSON object.")
    return event


def generate_test_header(raw_body: Body, secret: str, timestamp: Optional[int] = None) -> str:
    """Build a header value, for testing your own handler."""
    ts = int(time.time()) if timestamp is None else timestamp
    return f"t={ts},v1={compute_signature(ts, raw_body, secret)}"
