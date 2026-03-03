# PayAdmit PHP Module (Nginx + Subdirectory Deployment)

This repository contains a copy-ready PayAdmit module in `payadmit/`.

Primary flow:

- your site form posts to `payadmit/create-payment.php`;
- module creates payment via PayAdmit API;
- customer is redirected to PayAdmit `result.redirectUrl`;
- after payment, customer is redirected to `/site/dir-success/` (configurable), with forwarded website query params such as `clickid`;
- payload now includes `returnUrl`, `pendingReturnUrl`, `successReturnUrl`, `declineReturnUrl` (`returnUrl` is set equal to `successReturnUrl`);
- webhook callbacks are accepted by `payadmit/webhook.php`;
- successful `COMPLETED` deposit webhooks can send a conversion postback to Binom-compatible URLs using `click_id`;
- events are written to separate daily log files.

## What to copy to production

Copy only:

- `payadmit/`

Minimal PHP integration:

```php
<?php require_once __DIR__ . '/payadmit/integration.php'; ?>

<form action="<?= htmlspecialchars(payadmit_create_payment_path(), ENT_QUOTES, 'UTF-8') ?>" method="post">
  <?php payadmit_render_forward_query_inputs(); ?>
  <button type="submit">Pay Now</button>
</form>
```

Optional helper for displaying the configured fixed amount:

```php
<?= htmlspecialchars(payadmit_amount_label(), ENT_QUOTES, 'UTF-8') ?>
```

Optional form fields supported by `create-payment.php`:

- `amount` (numeric, `> 0`)
- `currency` (3-letter code, for example `PLN`)
- `customer_email` (valid email)

If omitted or invalid, values from `payadmit/config/variables.php` are used.

To forward current page query params, use the helper from `payadmit/integration.php`.
Only params listed in `FORWARDED_PARAM_KEYS` are persisted, appended to the success URL, appended to the webhook URL, and later attached to webhook log events.

PHP page example:

```php
<?php require_once __DIR__ . '/payadmit/integration.php'; ?>

<form action="/site/payadmit/create-payment.php" method="post">
  <?php payadmit_render_forward_query_inputs(); ?>
</form>
```

Plain HTML + JS example:

```html
<script>
  const form = document.querySelector('form[action="/site/payadmit/create-payment.php"]');
  const params = new URLSearchParams(window.location.search);
  for (const [key, value] of params.entries()) {
    const input = document.createElement('input');
    input.type = 'hidden';
    input.name = `forward_query[${key}]`;
    input.value = value;
    form.appendChild(input);
  }
</script>
```

## Module files

- `payadmit/create-payment.php` - create payment and redirect.
- `payadmit/webhook.php` - callback receiver and logger.
- `payadmit/integration.php` - tiny helper for rendering allowed forwarded query params in your form.
- `payadmit/config/variables.php` - all runtime settings.
- `payadmit/lib/logger.php` - JSONL logger with redaction.
- `payadmit/lib/postback-sender.php` - conversion postback sender with retry delays `1, 2, 5`.
- `payadmit/lib/postback-store.php` - simple duplicate protection for postbacks.
- `payadmit/lib/tracking-store.php` - local tracking param store by `referenceId`.
- `payadmit/lib/webhook-payment-data.php` - typed webhook data wrapper.
- `payadmit/lib/payadmit-client.php` - cURL HTTP client.
- `payadmit/logs/payment-YYYY-MM-DD.log` - daily payment log.
- `payadmit/logs/webhook-YYYY-MM-DD.log` - daily webhook-only log.
- `payadmit/logs/error-YYYY-MM-DD.log` - daily error log.

## Required config

Open `payadmit/config/variables.php` and set:

- `PAYADMIT_API_KEY`
- `BASE_URL` (only scheme + host, e.g. `https://example.com`)
- `SITE_BASE_PATH` (site prefix, e.g. `/site`, or empty string for domain root)
- path settings for your site structure:
  - `CREATE_PAYMENT_PATH`
  - `LANDING_RETURN_PATH`
  - `SUCCESS_RETURN_PATH`
  - `PENDING_RETURN_PATH`
  - `DECLINE_RETURN_PATH`
- `WEBHOOK_PATH`
- `FORWARDED_PARAM_KEYS`
  - `PAYMENT_LOG_PATH`
  - `WEBHOOK_LOG_PATH`
  - `ERROR_LOG_PATH`
  - `POSTBACK_ENABLED`
  - `POSTBACK_URL_TEMPLATE`
  - `POSTBACK_CLICK_ID_KEY`
  - `POSTBACK_SUCCESS_STATES`
  - `POSTBACK_RETRY_DELAYS`
  - `POSTBACK_TIMEOUT_SECONDS`
  - `POSTBACK_STORE_DIR`

Current defaults are prepared for:

- domain root deployment when `SITE_BASE_PATH=''`
- subdirectory deployment by changing only `SITE_BASE_PATH`

Path resolution rule:

- absolute URL like `https://...` is used as-is
- non-absolute path like `/payadmit/webhook.php` becomes:
  - `BASE_URL + SITE_BASE_PATH + /payadmit/webhook.php`

Example:

- `BASE_URL = https://example.com`
- `SITE_BASE_PATH = /site`
- `WEBHOOK_PATH = /payadmit/webhook.php`
- final webhook URL = `https://example.com/site/payadmit/webhook.php`

## Nginx security (no .htaccess)

Protect module internals from public access:

```nginx
location ^~ /site/payadmit/config/ { deny all; }
location ^~ /site/payadmit/logs/ { deny all; }

location ~* ^/site/payadmit/.*\.(log|env)$ {
    deny all;
}
```

## Local run (optional)

```bash
php -S 127.0.0.1:8080
```

## Run tests

Install test dependencies:

```bash
composer install
```

Run the suite:

```bash
composer test
```

## Logs

- `payment-YYYY-MM-DD.log`
  - `payment_create_request`
  - `payment_create_response`
  - `payment_redirect`
- `webhook-YYYY-MM-DD.log`
  - `webhook_received`
  - `webhook_invalid_json`
  - `webhook_non_post`
- `error-YYYY-MM-DD.log`
  - `payment_create_error`

Sensitive fields (keys, tokens, card data) are redacted automatically.
Selected tracking params such as `clickid` are stored locally by `referenceId`, attached to success and webhook URLs, and included in webhook log entries as `trackingParams`.

## Conversion postback

For successful deposit webhooks, the module can send a POST request to a Binom-compatible URL template.
By default, `clickid` is read from the webhook query string first, then from stored tracking params, then from the webhook payload.

Default template:

```text
http://desobest.com/c57vl5k.php?cnv_id={clickid}&payout=35&cnv_status=sale
```

Default behavior:

- postback is sent only when webhook state is `COMPLETED` and payment type is `DEPOSIT`
- `clickid` is taken from webhook query params by default and can also fall back to stored tracking params or webhook payload
- add `clickid` to `FORWARDED_PARAM_KEYS` if you want it to propagate from the landing page into `successReturnUrl` and `webhookUrl`
- one immediate request is made, then retries use delays `1`, `2`, and `5` seconds
- after a successful postback, the module stores the `referenceId`/payment identity locally and skips duplicates

Additional webhook log events:

- `webhook_postback_sent`
- `webhook_postback_failed`
- `webhook_postback_skipped`
