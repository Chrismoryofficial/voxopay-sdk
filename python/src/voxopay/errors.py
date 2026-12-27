"""Exceptions raised by the VoxoPay SDK."""

from __future__ import annotations

import json
from typing import Any, Dict, Optional


class VoxoPayError(Exception):
    """Base class for everything this SDK raises."""


class VoxoPayConnectionError(VoxoPayError):
    """No response was received (DNS, TLS, refused connection, timeout).

    For a POST the outcome is unknown: retry it only with the same
    idempotency key you sent the first time.
    """


class SignatureVerificationError(VoxoPayError):
    """A webhook's X-Voxo-Signature header did not verify. Respond 400."""


class ApiError(VoxoPayError):
    """The API answered ``{"error": {"code", "message", "details"?, "reference"?}}``.

    Branch on ``code``, never on the message.
    """

    def __init__(
        self,
        message: str,
        *,
        status: int,
        code: str,
        details: Optional[Dict[str, Any]] = None,
        reference: Optional[str] = None,
        raw_body: Optional[str] = None,
    ) -> None:
        super().__init__(message)
        self.message = message
        self.status = status
        self.code = code
        self.details: Dict[str, Any] = details or {}
        self.reference = reference
        self.raw_body = raw_body

    def __repr__(self) -> str:
        return f"{type(self).__name__}(status={self.status!r}, code={self.code!r}, message={self.message!r})"


class InvalidRequestError(ApiError):
    """400 / 422: malformed or failed validation. ``details['fields']`` names the fields."""


class AuthenticationError(ApiError):
    """401: the key is missing, wrong, expired or revoked."""


class PermissionDeniedError(ApiError):
    """403: the key cannot do this (scope, IP allowlist, live access)."""


class NotFoundError(ApiError):
    """404: no such object, or not yours."""


class ConflictError(ApiError):
    """409: for example an idempotency key reused with a different body."""


class RateLimitError(ApiError):
    """429: rate limited."""

    @property
    def retry_after(self) -> Optional[float]:
        """Seconds to wait, from ``error.details.retryAfter`` when present."""
        value = self.details.get("retryAfter")
        try:
            return float(value) if value is not None else None
        except (TypeError, ValueError):
            return None


class ServerError(ApiError):
    """5xx: server-side failure. Safe to retry with the same idempotency key."""


def error_from_response(status: int, raw_body: str) -> ApiError:
    error: Dict[str, Any] = {}
    try:
        parsed = json.loads(raw_body)
        if isinstance(parsed, dict) and isinstance(parsed.get("error"), dict):
            error = parsed["error"]
    except ValueError:
        pass

    code = error.get("code") if isinstance(error.get("code"), str) else f"http_{status}"
    message = error.get("message") if isinstance(error.get("message"), str) else f"VoxoPay answered HTTP {status}."
    details = error.get("details") if isinstance(error.get("details"), dict) else {}
    reference = error.get("reference") if isinstance(error.get("reference"), str) else None

    if status in (400, 422):
        cls: type = InvalidRequestError
    elif status == 401:
        cls = AuthenticationError
    elif status == 403:
        cls = PermissionDeniedError
    elif status == 404:
        cls = NotFoundError
    elif status == 409:
        cls = ConflictError
    elif status == 429:
        cls = RateLimitError
    elif status >= 500:
        cls = ServerError
    else:
        cls = ApiError

    return cls(message, status=status, code=code, details=details, reference=reference, raw_body=raw_body)
