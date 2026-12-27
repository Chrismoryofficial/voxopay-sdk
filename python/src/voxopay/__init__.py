"""VoxoPay: a small client for the VoxoPay payment gateway API."""

from .client import VoxoPay, Transport, __version__, urllib_transport
from .errors import (
    ApiError,
    AuthenticationError,
    ConflictError,
    InvalidRequestError,
    NotFoundError,
    PermissionDeniedError,
    RateLimitError,
    ServerError,
    SignatureVerificationError,
    VoxoPayConnectionError,
    VoxoPayError,
)
from .webhooks import (
    DEFAULT_TOLERANCE,
    EVENT_ID_HEADER,
    SIGNATURE_HEADER,
    compute_signature,
    construct_event,
    generate_test_header,
    verify_signature,
)

__all__ = [
    "VoxoPay",
    "Transport",
    "urllib_transport",
    "__version__",
    "VoxoPayError",
    "VoxoPayConnectionError",
    "ApiError",
    "InvalidRequestError",
    "AuthenticationError",
    "PermissionDeniedError",
    "NotFoundError",
    "ConflictError",
    "RateLimitError",
    "ServerError",
    "SignatureVerificationError",
    "SIGNATURE_HEADER",
    "EVENT_ID_HEADER",
    "DEFAULT_TOLERANCE",
    "compute_signature",
    "verify_signature",
    "construct_event",
    "generate_test_header",
]
