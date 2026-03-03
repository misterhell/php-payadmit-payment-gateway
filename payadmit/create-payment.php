<?php
declare(strict_types=1);

$config = require __DIR__ . '/config/variables.php';
require_once __DIR__ . '/lib/logger.php';
require_once __DIR__ . '/lib/payadmit-client.php';
require_once __DIR__ . '/lib/tracking-store.php';
require_once __DIR__ . '/lib/url-utils.php';
require_once __DIR__ . '/lib/input-utils.php';

$paymentLogConfig = with_log_path($config, 'PAYMENT_LOG_PATH');
$errorLogConfig = with_log_path($config, 'ERROR_LOG_PATH');
$payadmitReturnUrlLimit = 256;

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
$forwardedQueryParams = collect_forwarded_query_params($config, $_GET, $_POST['forward_query'] ?? null);
$successReturnUrl = append_query_params_with_priority_limit(
    $successReturnUrl,
    $forwardedQueryParams,
    $payadmitReturnUrlLimit,
    ['clickid']
);
$returnUrl = $successReturnUrl;
$webhookUrl = append_query_params_to_url($webhookUrl, $forwardedQueryParams);
store_tracking_context($config, $referenceId, $forwardedQueryParams);

$validatedReturnUrls = [
    'returnUrl' => $returnUrl,
    'pendingReturnUrl' => $pendingReturnUrl,
    'successReturnUrl' => $successReturnUrl,
    'declineReturnUrl' => $declineReturnUrl,
];

foreach ($validatedReturnUrls as $urlKey => $urlValue) {
    if (strlen($urlValue) <= $payadmitReturnUrlLimit) {
        continue;
    }

    log_event($errorLogConfig, 'payment_create_error', [
        'referenceId' => $referenceId,
        'error' => $urlKey . ' exceeds PayAdmit limit of 256 characters',
        'urlKey' => $urlKey,
        'urlLength' => strlen($urlValue),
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
    <p>Configured return URL is too long for PayAdmit.</p>
    <p><a href="<?= htmlspecialchars(build_site_path((string)($config['SITE_BASE_PATH'] ?? ''), (string)($config['LANDING_RETURN_PATH'] ?? '/site/dir1/')), ENT_QUOTES, 'UTF-8') ?>">Back to landing page</a></p>
</div>
</body>
</html>
<?php
    exit;
}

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
    'webhookQuery' => $forwardedQueryParams,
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
    <p><a href="<?= htmlspecialchars(build_site_path((string)($config['SITE_BASE_PATH'] ?? ''), (string)($config['LANDING_RETURN_PATH'] ?? '/site/dir1/')), ENT_QUOTES, 'UTF-8') ?>">Back to landing page</a></p>
</div>
</body>
</html>
<?php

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
