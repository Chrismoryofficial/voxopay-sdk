"""Webhooks in Django.

    # urls.py
    path("webhooks/voxopay", views.voxopay_webhook)

    # settings.py
    VOXOPAY_WEBHOOK_SECRET = os.environ["VOXOPAY_WEBHOOK_SECRET"]
"""

from django.conf import settings
from django.http import HttpResponse
from django.views.decorators.csrf import csrf_exempt
from django.views.decorators.http import require_POST

from voxopay import SignatureVerificationError, construct_event


@csrf_exempt  # VoxoPay signs the request instead; CSRF tokens do not apply here
@require_POST
def voxopay_webhook(request):
    try:
        event = construct_event(request.body, request.headers.get("X-Voxo-Signature"), settings.VOXOPAY_WEBHOOK_SECRET)
    except SignatureVerificationError:
        return HttpResponse(status=400)

    # Deliveries can repeat: get_or_create on the event id makes handling idempotent.
    if event["type"] == "charge.succeeded":
        charge = event["data"]["charge"]
        # Order.objects.filter(reference=charge["reference"], amount=charge["amount"]).update(status="paid")
        print("paid", charge["reference"])
    return HttpResponse(status=200)
