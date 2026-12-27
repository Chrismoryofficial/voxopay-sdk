"""A webhook receiver using only the standard library.

    pip install ./python
    VOXOPAY_WEBHOOK_SECRET=whsec_xxx python examples/python/webhook_server.py
"""

import os
from http.server import BaseHTTPRequestHandler, HTTPServer

from voxopay import SignatureVerificationError, construct_event

SECRET = os.environ.get("VOXOPAY_WEBHOOK_SECRET", "")
SEEN = set()  # use your database in production


class Handler(BaseHTTPRequestHandler):
    def do_POST(self):
        if self.path != "/webhooks/voxopay":
            self.send_response(404)
            self.end_headers()
            return

        raw_body = self.rfile.read(int(self.headers.get("Content-Length", 0)))  # raw bytes
        try:
            event = construct_event(raw_body, self.headers.get("X-Voxo-Signature"), SECRET)
        except SignatureVerificationError:
            self.send_response(400)
            self.end_headers()
            return

        # Deliveries can repeat; deduplicate on the event id.
        if event["id"] not in SEEN:
            SEEN.add(event["id"])
            if event["type"] == "charge.succeeded":
                print("paid", event["data"]["charge"]["id"])  # mark the order paid here

        # Answer 2xx quickly; do slow work afterwards.
        self.send_response(200)
        self.end_headers()


if __name__ == "__main__":
    print("Listening on http://127.0.0.1:8000/webhooks/voxopay")
    HTTPServer(("127.0.0.1", 8000), Handler).serve_forever()
