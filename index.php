<?php
declare(strict_types=1);

$config = require __DIR__ . '/payadmit/config/variables.php';
$amount = number_format((float)($config['PAYMENT_AMOUNT'] ?? 0), 2, '.', '');
$currency = (string)($config['PAYMENT_CURRENCY'] ?? 'EUR');
$createPaymentPath = build_site_path(
    (string)($config['SITE_BASE_PATH'] ?? ''),
    (string)($config['CREATE_PAYMENT_PATH'] ?? '/payadmit/create-payment.php')
);
$forwardQuery = collect_safe_query_params($_GET);
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>PayAdmit Test Landing</title>
    <style>
        body {
            margin: 0;
            font-family: Arial, sans-serif;
            background: #f6f8fb;
            color: #1f2937;
        }
        .wrap {
            max-width: 620px;
            margin: 60px auto;
            padding: 24px;
            background: #fff;
            border-radius: 12px;
            box-shadow: 0 8px 30px rgba(17, 24, 39, 0.08);
        }
        h1 { margin-top: 0; font-size: 26px; }
        p { line-height: 1.5; }
        .details {
            background: #f3f4f6;
            border: 1px solid #e5e7eb;
            border-radius: 8px;
            padding: 12px;
            margin: 18px 0 22px;
        }
        button {
            border: 0;
            border-radius: 10px;
            padding: 14px 22px;
            background: #0f766e;
            color: #fff;
            font-size: 16px;
            cursor: pointer;
        }
        button:hover { background: #0d5f59; }
    </style>
</head>
<body>
<div class="wrap">
    <h1>PayAdmit Test Payment</h1>
    <p>Click the button below to create a payment and continue to the payment page.</p>
    <div class="details">
        <strong>Amount:</strong> <?= htmlspecialchars($amount . ' ' . $currency, ENT_QUOTES, 'UTF-8') ?>
    </div>
    <form action="<?= htmlspecialchars($createPaymentPath, ENT_QUOTES, 'UTF-8') ?>" method="post">
        <?php foreach ($forwardQuery as $key => $value): ?>
            <input type="hidden" name="forward_query[<?= htmlspecialchars($key, ENT_QUOTES, 'UTF-8') ?>]" value="<?= htmlspecialchars($value, ENT_QUOTES, 'UTF-8') ?>">
        <?php endforeach; ?>
        <button type="submit">Pay Now</button>
    </form>
</div>
</body>
</html>
<?php

function collect_safe_query_params(array $query): array
{
    $safe = [];

    foreach ($query as $key => $value) {
        if (!is_string($key) || !is_scalar($value)) {
            continue;
        }

        $trimmedKey = trim($key);
        if ($trimmedKey === '' || preg_match('/^[A-Za-z0-9_.-]+$/', $trimmedKey) !== 1) {
            continue;
        }

        $trimmedValue = trim((string)$value);
        if ($trimmedValue === '') {
            continue;
        }

        $safe[$trimmedKey] = $trimmedValue;
    }

    return $safe;
}

function build_site_path(string $siteBasePath, string $path): string
{
    if (preg_match('#^https?://#i', $path) === 1) {
        return $path;
    }

    $siteBasePath = normalize_site_base_path($siteBasePath);
    $path = trim($path);

    if ($path === '') {
        return $siteBasePath !== '' ? $siteBasePath : '/';
    }

    if ($path[0] === '?' || $path[0] === '#') {
        return ($siteBasePath !== '' ? $siteBasePath : '/') . $path;
    }

    $path = '/' . ltrim($path, '/');
    if ($siteBasePath !== '' && ($path === $siteBasePath || str_starts_with($path, $siteBasePath . '/'))) {
        return $path;
    }

    return ($siteBasePath !== '' ? $siteBasePath : '') . $path;
}

function normalize_site_base_path(string $siteBasePath): string
{
    $siteBasePath = trim($siteBasePath);
    if ($siteBasePath === '' || $siteBasePath === '/') {
        return '';
    }

    return '/' . trim($siteBasePath, '/');
}
