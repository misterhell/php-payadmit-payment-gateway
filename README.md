# PayAdmit PHP Module (Nginx + Subdirectory Deployment)

This repository contains a copy-ready PayAdmit module in `payadmit/`.

Primary flow:

- your site form posts to `payadmit/create-payment.php`;
- module creates payment via PayAdmit API;
- customer is redirected to PayAdmit `result.redirectUrl`;
- after payment, customer is redirected to `/site/dir-success/` (configurable), with forwarded website query params;
- payload now includes `returnUrl`, `pendingReturnUrl`, `successReturnUrl`, `declineReturnUrl` (`returnUrl` is set equal to `successReturnUrl`);
- webhook callbacks are accepted by `payadmit/webhook.php`;
- all events are written to `payadmit/logs/payadmit.log`.

## What to copy to production

Copy only:

- `payadmit/`

Then update your site form action (for example from `/site/dir1/index.php`):

```html
<form action="/site/payadmit/create-payment.php" method="post">
  <input type="hidden" name="amount" value="10.00">
  <input type="hidden" name="currency" value="PLN">
  <input type="hidden" name="customer_email" value="customer@example.com">
  <button type="submit">Pay Now</button>
</form>
```

Optional form fields supported by `create-payment.php`:

- `amount` (numeric, `> 0`)
- `currency` (3-letter code, for example `PLN`)
- `customer_email` (valid email)

If omitted or invalid, values from `payadmit/config/variables.php` are used.

To forward all current page query params to the success redirect URL, add hidden `forward_query[...]` inputs.

PHP page example:

```php
<?php foreach ($_GET as $k => $v): ?>
  <input type="hidden" name="forward_query[<?= htmlspecialchars($k, ENT_QUOTES, 'UTF-8') ?>]" value="<?= htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8') ?>">
<?php endforeach; ?>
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
- `payadmit/config/variables.php` - all runtime settings.
- `payadmit/lib/logger.php` - JSONL logger with redaction.
- `payadmit/lib/payadmit-client.php` - cURL HTTP client.
- `payadmit/logs/payadmit.log` - runtime event log.

## Required config

Open `payadmit/config/variables.php` and set:

- `PAYADMIT_API_KEY`
- `BASE_URL` (only scheme + host, e.g. `https://example.com`)
- path settings for your site structure:
  - `CREATE_PAYMENT_PATH`
  - `LANDING_RETURN_PATH`
  - `SUCCESS_RETURN_PATH`
  - `PENDING_RETURN_PATH`
  - `DECLINE_RETURN_PATH`
  - `WEBHOOK_PATH`

Current defaults are prepared for:

- landing page: `/site/dir1/`
- success page: `/site/dir-success/`
- module path: `/site/payadmit/`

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

## Logged events

- `payment_create_request`
- `payment_create_response`
- `payment_redirect`
- `payment_create_error`
- `webhook_received`
- `webhook_invalid_json`

Sensitive fields (keys, tokens, card data) are redacted automatically.
