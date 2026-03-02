<?php
declare(strict_types=1);

$config = require __DIR__ . '/config/variables.php';
require_once __DIR__ . '/lib/logger.php';
require_once __DIR__ . '/lib/payadmit-client.php';
require_once __DIR__ . '/lib/tracking-store.php';

$paymentLogConfig = with_log_path($config, 'PAYMENT_LOG_PATH');
$errorLogConfig = with_log_path($config, 'ERROR_LOG_PATH');

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    http_response_code(405);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'Method Not Allowed';
    exit;
}

$referenceId = sprintf('landing_%s_%s', gmdate('Ymd_His'), bin2hex(random_bytes(3)));
$successReturnUrl = build_absolute_url(
    (string)($config['BASE_URL'] ?? ''),
    (string)($config['SITE_BASE_PATH'] ?? ''),
    (string)($config['SUCCESS_RETURN_PATH'] ?? '/site/dir-success/')
);
$pendingReturnUrl = build_absolute_url(
    (string)($config['BASE_URL'] ?? ''),
    (string)($config['SITE_BASE_PATH'] ?? ''),
    (string)($config['PENDING_RETURN_PATH'] ?? '/site/dir-success/?result=pending')
);
$declineReturnUrl = build_absolute_url(
    (string)($config['BASE_URL'] ?? ''),
    (string)($config['SITE_BASE_PATH'] ?? ''),
    (string)($config['DECLINE_RETURN_PATH'] ?? '/site/dir-success/?result=decline')
);
$webhookUrl = build_absolute_url(
    (string)($config['BASE_URL'] ?? ''),
    (string)($config['SITE_BASE_PATH'] ?? ''),
    (string)($config['WEBHOOK_PATH'] ?? 'payadmit/webhook.php')
);
$amount = resolve_amount($_POST['amount'] ?? null, (float)($config['PAYMENT_AMOUNT'] ?? 10.00));
$currency = resolve_currency($_POST['currency'] ?? null, (string)($config['PAYMENT_CURRENCY'] ?? 'EUR'));
$customerEmail = resolve_email($_POST['customer_email'] ?? null, (string)($config['CUSTOMER_EMAIL'] ?? 'customer@example.com'));
$forwardedQueryParams = collect_forwarded_query_params($config);
$successReturnUrl = append_query_params_to_url($successReturnUrl, $forwardedQueryParams);
$returnUrl = $successReturnUrl;
store_tracking_context($config, $referenceId, $forwardedQueryParams);

$payload = [
    'referenceId' => $referenceId,
    'paymentType' => 'DEPOSIT',
    'paymentMethod' => (string)($config['PAYMENT_METHOD'] ?? 'BASIC_CARD'),
    'amount' => $amount,
    'currency' => $currency,
    'customer' => [
        'email' => $customerEmail,
        'ip' => get_client_ip(),
    ],
    'returnUrl' => $returnUrl,
    'pendingReturnUrl' => $pendingReturnUrl,
    'successReturnUrl' => $successReturnUrl,
    'declineReturnUrl' => $declineReturnUrl,
    'webhookUrl' => $webhookUrl,
];

log_event($paymentLogConfig, 'payment_create_request', [
    'referenceId' => $referenceId,
    'forwardedSuccessQuery' => $forwardedQueryParams,
    'payload' => $payload,
]);

$response = create_payadmit_payment($config, $payload);

log_event($paymentLogConfig, 'payment_create_response', [
    'referenceId' => $referenceId,
    'statusCode' => $response['status_code'] ?? 0,
    'body' => $response['body'] ?? null,
    'rawResponse' => is_string($response['raw_response'] ?? null) ? $response['raw_response'] : null,
    'error' => $response['error'] ?? null,
]);

$redirectUrl = null;
if (is_array($response['body'] ?? null)) {
    $redirect = $response['body']['result']['redirectUrl'] ?? null;
    if (is_string($redirect) && $redirect !== '') {
        $redirectUrl = $redirect;
    }
}

if (($response['status_code'] ?? 0) === 200 && is_string($redirectUrl)) {
    log_event($paymentLogConfig, 'payment_redirect', [
        'referenceId' => $referenceId,
        'redirectUrl' => $redirectUrl,
    ]);

    header('Location: ' . $redirectUrl, true, 302);
    exit;
}

log_event($errorLogConfig, 'payment_create_error', [
    'referenceId' => $referenceId,
    'statusCode' => $response['status_code'] ?? 0,
    'error' => $response['error'] ?? 'Missing redirectUrl or invalid response',
]);

http_response_code(502);
header('Content-Type: text/html; charset=utf-8');
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>Payment Creation Error</title>
    <style>
        body { font-family: Arial, sans-serif; background: #f8fafc; color: #111827; margin: 0; }
        .box { max-width: 640px; margin: 60px auto; background: #fff; border: 1px solid #e5e7eb; border-radius: 12px; padding: 24px; }
        a { color: #0f766e; text-decoration: none; }
    </style>
</head>
<body>
<div class="box">
    <h1>Failed to create payment</h1>
    <!-- <p>Check your settings in <code>config/variables.php</code> and logs in <code>logs/payadmit.log</code>.</p> -->
    <!-- <p>Reference ID: <strong><?= htmlspecialchars($referenceId, ENT_QUOTES, 'UTF-8') ?></strong></p> -->
    <p><a href="<?= htmlspecialchars((string)($config['LANDING_RETURN_PATH'] ?? '/site/dir1/'), ENT_QUOTES, 'UTF-8') ?>">Back to landing page</a></p>
</div>
</body>
</html>
<?php

function build_absolute_url(string $baseUrl, string $siteBasePath, string $path): string
{
    if (preg_match('#^https?://#i', $path) === 1) {
        return $path;
    }

    $baseUrl = rtrim($baseUrl, '/');
    if ($baseUrl === '') {
        return build_site_path($siteBasePath, $path);
    }

    return $baseUrl . build_site_path($siteBasePath, $path);
}

function build_site_path(string $siteBasePath, string $path): string
{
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

function get_client_ip(): string
{
    $forwardedFor = (string)($_SERVER['HTTP_X_FORWARDED_FOR'] ?? '');
    if ($forwardedFor !== '') {
        $parts = explode(',', $forwardedFor);
        $candidate = trim($parts[0]);
        if ($candidate !== '') {
            return $candidate;
        }
    }

    $realIp = (string)($_SERVER['HTTP_X_REAL_IP'] ?? '');
    if ($realIp !== '') {
        return $realIp;
    }

    return (string)($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0');
}

function resolve_amount(mixed $postAmount, float $default): float
{
    if (is_string($postAmount) || is_numeric($postAmount)) {
        $candidate = (float)$postAmount;
        if ($candidate > 0) {
            return $candidate;
        }
    }

    return $default;
}

function resolve_currency(mixed $postCurrency, string $default): string
{
    if (is_string($postCurrency)) {
        $candidate = strtoupper(trim($postCurrency));
        if (preg_match('/^[A-Z]{3}$/', $candidate) === 1) {
            return $candidate;
        }
    }

    return strtoupper(trim($default)) ?: 'EUR';
}

function resolve_email(mixed $postEmail, string $default): string
{
    if (is_string($postEmail)) {
        $candidate = trim($postEmail);
        if (filter_var($candidate, FILTER_VALIDATE_EMAIL)) {
            return $candidate;
        }
    }

    return $default;
}

function collect_forwarded_query_params(array $config): array
{
    $params = [];
    $allowedKeys = get_allowed_forward_param_keys($config);
    if ($allowedKeys === []) {
        return $params;
    }

    // Allow query params passed directly to create-payment endpoint.
    foreach ($_GET as $key => $value) {
        if (is_array($value)) {
            continue;
        }
        add_forward_param($params, (string)$key, $value, $allowedKeys);
    }

    // Preferred way: website forwards original page query as forward_query[key]=value.
    $forwardFromPost = $_POST['forward_query'] ?? null;
    if (is_array($forwardFromPost)) {
        foreach ($forwardFromPost as $key => $value) {
            if (is_array($value)) {
                continue;
            }
            add_forward_param($params, (string)$key, $value, $allowedKeys);
        }
    } elseif (is_string($forwardFromPost) && $forwardFromPost !== '') {
        $parsed = [];
        parse_str($forwardFromPost, $parsed);
        foreach ($parsed as $key => $value) {
            if (is_array($value)) {
                continue;
            }
            add_forward_param($params, (string)$key, $value, $allowedKeys);
        }
    }

    return $params;
}

function get_allowed_forward_param_keys(array $config): array
{
    $keys = $config['FORWARDED_PARAM_KEYS'] ?? [];
    if (!is_array($keys)) {
        return [];
    }

    $allowed = [];
    foreach ($keys as $key) {
        if (!is_string($key)) {
            continue;
        }

        $normalized = trim($key);
        if ($normalized === '' || preg_match('/^[A-Za-z0-9_.-]+$/', $normalized) !== 1) {
            continue;
        }

        $allowed[$normalized] = true;
    }

    return $allowed;
}

function add_forward_param(array &$params, string $key, mixed $value, array $allowedKeys): void
{
    $key = trim($key);
    if ($key === '' || strlen($key) > 64) {
        return;
    }

    // Keep query keys predictable and safe.
    if (preg_match('/^[A-Za-z0-9_.-]+$/', $key) !== 1) {
        return;
    }

    if (!isset($allowedKeys[$key])) {
        return;
    }

    if (!is_scalar($value) && $value !== null) {
        return;
    }

    $stringValue = trim((string)($value ?? ''));
    if ($stringValue === '') {
        return;
    }

    $params[$key] = substr($stringValue, 0, 512);
}

function append_query_params_to_url(string $url, array $params): string
{
    if ($params === []) {
        return $url;
    }

    $parts = parse_url($url);
    if (!is_array($parts)) {
        return $url;
    }

    $existing = [];
    if (isset($parts['query']) && is_string($parts['query'])) {
        parse_str($parts['query'], $existing);
    }

    // Existing success URL params win to avoid accidental override.
    $merged = $existing + $params;
    $query = http_build_query($merged, '', '&', PHP_QUERY_RFC3986);

    $scheme = isset($parts['scheme']) ? $parts['scheme'] . '://' : '';
    $host = $parts['host'] ?? '';
    $port = isset($parts['port']) ? ':' . $parts['port'] : '';
    $user = $parts['user'] ?? '';
    $pass = isset($parts['pass']) ? ':' . $parts['pass'] : '';
    $auth = $user !== '' ? $user . $pass . '@' : '';
    $path = $parts['path'] ?? '';
    $fragment = isset($parts['fragment']) ? '#' . $parts['fragment'] : '';

    return $scheme . $auth . $host . $port . $path . ($query !== '' ? '?' . $query : '') . $fragment;
}
