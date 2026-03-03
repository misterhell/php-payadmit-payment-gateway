# AGENTS.md

## Project Overview

This repository contains a copy-ready PayAdmit module for redirect payments.

Main flow:
1. Site form posts to `payadmit/create-payment.php` (optional overrides: `amount`, `currency`, `customer_email`; optional `forward_query[...]` for URL param forwarding).
2. `create-payment.php` creates a `DEPOSIT` payment via PayAdmit API.
3. User is redirected to `result.redirectUrl`.
4. User is returned to configured success/decline pages (default success: `/site/dir-success/`), with forwarded query params such as `clickid` attached to the success URL.
5. Request payload includes `returnUrl`, `pendingReturnUrl`, `successReturnUrl`, and `declineReturnUrl`; `returnUrl` mirrors `successReturnUrl`.
6. PayAdmit callback is accepted by `payadmit/webhook.php`.
7. Payment events are logged separately to daily files under `payadmit/logs/` (for example `payment-2026-03-02.log`).
8. Webhook events are logged separately to daily files under `payadmit/logs/` (for example `webhook-2026-03-02.log`).
9. Errors are logged separately to daily files under `payadmit/logs/` (for example `error-2026-03-02.log`).
10. Whitelisted tracking params such as `clickid` are stored locally by `referenceId`, attached to `successReturnUrl` and `webhookUrl`, and attached to webhook log entries.
11. Successful `COMPLETED` `DEPOSIT` webhooks may trigger a configurable postback request, with simple retries and duplicate protection.
12. `test-postback.php` is a receive-only test endpoint for validating incoming postback requests and logging their contents.

## Stack and Constraints

- PHP without frameworks.
- Runtime target: PHP 8.0+.
- No runtime Composer dependencies.
- Dev dependency allowed: PHPUnit for tests.
- HTTP client: native cURL.
- Config storage: `payadmit/config/variables.php`.
- Target deployment: Nginx with project living in subdirectories.
- Do not rely on `.htaccess`.

## Important Files

- `payadmit/create-payment.php`: builds payload, calls PayAdmit, handles redirect/errors.
- `payadmit/webhook.php`: accepts callback payload and logs it.
- `payadmit/integration.php`: minimal site integration helper; resolve the payment form action and render allowed forwarded params with one function call each.
- `payadmit/lib/payadmit-client.php`: cURL request wrapper for create payment.
- `payadmit/lib/logger.php`: JSONL logger with sensitive field redaction.
- `payadmit/lib/postback-sender.php`: sends configurable conversion postbacks with retry delays.
- `payadmit/lib/postback-store.php`: stores postback delivery markers to avoid duplicate conversions.
- `payadmit/lib/tracking-store.php`: persists whitelisted tracking params for webhook enrichment.
- `payadmit/lib/webhook-payment-data.php`: typed webhook wrapper used by postback flow.
- `test-postback.php`: local/manual receiver for testing incoming postbacks without forwarding them anywhere else.
- `payadmit/config/variables.php`: all environment-specific values.
- `payadmit/config/variables.php.example`: clean template for environment setup.

## Configuration Rules

- Never hardcode real credentials in source code.
- Keep API key in environment (`PAYADMIT_API_KEY`) or private server config.
- `BASE_URL` must be public and match current domain.
- `SITE_BASE_PATH` is the single prefix for subdirectory deployment.
- Non-absolute configured paths are resolved as `BASE_URL + SITE_BASE_PATH + PATH` unless they are already absolute URLs.
- `FORWARDED_PARAM_KEYS` is the source of truth for which incoming params are persisted and attached to success URLs, webhook URLs, and webhook events.
- `POSTBACK_URL_TEMPLATE` is the source of truth for the conversion endpoint; default click ID handling expects `{clickid}` and reads it from webhook query params first.
- `POSTBACK_STORE_DIR` must stay writable by PHP so duplicate postbacks can be suppressed.
- `test-postback.php` writes to `payadmit/logs/test-postback-YYYY-MM-DD.log` and should only be used as a temporary test receiver.

## Security Rules

- Do not log Authorization headers or secret tokens.
- Do not log full card data or CVV-like values.
- Keep redaction behavior in `payadmit/lib/logger.php` intact.
- Keep Nginx deny rules for `payadmit/config/`, `payadmit/logs/`, and secret-like files.

## Development Guidelines

- Keep implementation simple and dependency-free.
- Preserve endpoint contracts and event names in logs.
- Prefer backward-compatible edits to `payadmit/` module entry files.
- If changing payload fields for PayAdmit, reflect it in `README.md`.

## Copy-to-Prod

1. Copy `payadmit/` to hosting (for example `/site/payadmit/`).
2. Set `payadmit/config/variables.php`.
3. Update site form action to `/site/payadmit/create-payment.php`.
4. Verify Nginx deny rules are active.

## Local Run (optional)

```bash
php -S 127.0.0.1:8080
```

## Manual Test Checklist

1. Open your site form page and click the payment button.
2. Confirm redirect to PayAdmit payment page.
3. Complete payment and verify redirect to `/site/dir-success/`.
4. Send a POST to `payadmit/webhook.php` and verify log entry.
5. Validate that the current daily log file in `payadmit/logs/` contains expected events.
6. For a successful webhook with `click_id`, verify `webhook_postback_sent` or `webhook_postback_failed` is written.
7. If testing postback delivery manually, point the template to `test-postback.php` and verify `test-postback-YYYY-MM-DD.log`.
