# Security policy

## Reporting a vulnerability

Please report security problems **privately**, through the support page on
the VoxoPay website. Do not open a public GitHub issue, pull request or
discussion for a vulnerability.

Include what you found, how to reproduce it, and which component it affects
(one of the client libraries in this repository, or the VoxoPay API itself).
We will acknowledge the report, keep you informed while we fix it, and credit
you if you would like.

## Handling keys safely

- A secret key (`sk_live_…`, `sk_test_…`) belongs on your server only, read
  from the environment or a secrets manager. Never commit one, never put one
  in a browser or mobile app, and never paste one into an issue or a chat.
- If a key may have leaked, revoke it in the dashboard under
  **Settings → API keys** and issue a new one.
- Verify every webhook signature against the raw request body, in constant
  time, with a timestamp window. The helpers in this repository do all three.

## Supported versions

Security fixes are released for the latest minor version of each client.
