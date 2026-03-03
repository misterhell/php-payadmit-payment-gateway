<?php
declare(strict_types=1);

$config = require __DIR__ . '/config/variables.php';
require_once __DIR__ . '/lib/logger.php';
require_once __DIR__ . '/lib/postback-sender.php';
require_once __DIR__ . '/lib/postback-store.php';
require_once __DIR__ . '/lib/tracking-store.php';
require_once __DIR__ . '/lib/webhook-payment-data.php';
require_once __DIR__ . '/lib/webhook-utils.php';
require_once __DIR__ . '/lib/input-utils.php';
$webhookLogConfig = with_log_path($config, 'WEBHOOK_LOG_PATH');
$errorLogConfig = with_log_path($config, 'ERROR_LOG_PATH');

header('Content-Type: application/json; charset=utf-8');

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    log_event($webhookLogConfig, 'webhook_non_post', [
        'method' => (string)($_SERVER['REQUEST_METHOD'] ?? 'UNKNOWN'),
        'uri' => (string)($_SERVER['REQUEST_URI'] ?? ''),
        'ip' => get_client_ip(),
    ]);

    http_response_code(200);
    echo json_encode(['ok' => true], JSON_UNESCAPED_SLASHES);
    exit;
}

$rawBody = file_get_contents('php://input');
$decodedBody = json_decode((string)$rawBody, true);

if (!is_array($decodedBody) || json_last_error() !== JSON_ERROR_NONE) {
    log_event($webhookLogConfig, 'webhook_invalid_json', [
        'ip' => get_client_ip(),
        'headers' => collect_headers(),
        'jsonError' => json_last_error_msg(),
        'rawBody' => (string)$rawBody,
    ]);

    http_response_code(200);
    echo json_encode(['ok' => true], JSON_UNESCAPED_SLASHES);
    exit;
}

$referenceId = pick_nested_value($decodedBody, [['referenceId'], ['result', 'referenceId'], ['data', 'referenceId']]);
$trackingParams = load_tracking_context($config, is_string($referenceId) ? $referenceId : null);
$trackingParams = array_merge($trackingParams, collect_query_tracking_params($config, $_GET));
$paymentData = WebhookPaymentData::fromPayload($decodedBody, $trackingParams);

log_event($webhookLogConfig, 'webhook_received', [
    'ip' => get_client_ip(),
    'headers' => collect_headers(),
    'normalized' => $paymentData->normalized(),
    'trackingParams' => $paymentData->trackingParams,
    'payload' => $decodedBody,
]);

process_conversion_postback($config, $webhookLogConfig, $errorLogConfig, $paymentData);

http_response_code(200);
echo json_encode(['ok' => true], JSON_UNESCAPED_SLASHES);

function collect_headers(): array
{
    if (function_exists('getallheaders')) {
        $headers = getallheaders();
        if (is_array($headers)) {
            return $headers;
        }
    }

    $headers = [];
    foreach ($_SERVER as $key => $value) {
        if (!str_starts_with($key, 'HTTP_')) {
            continue;
        }
        $headerName = str_replace('_', '-', strtolower(substr($key, 5)));
        $headers[$headerName] = (string)$value;
    }

    return $headers;
}

function pick_nested_value(array $source, array $paths): mixed
{
    foreach ($paths as $path) {
        $current = $source;
        $found = true;
        foreach ($path as $segment) {
            if (!is_array($current) || !array_key_exists($segment, $current)) {
                $found = false;
                break;
            }
            $current = $current[$segment];
        }

        if ($found && (is_string($current) || is_numeric($current) || is_bool($current))) {
            return $current;
        }
    }

    return null;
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

function process_conversion_postback(array $config, array $webhookLogConfig, array $errorLogConfig, WebhookPaymentData $paymentData): void
{
    if (!is_postback_enabled($config)) {
        return;
    }

    if (!$paymentData->isSuccessfulDeposit(get_postback_success_states($config))) {
        log_event($webhookLogConfig, 'webhook_postback_skipped', [
            'reason' => 'payment_not_eligible',
            'normalized' => $paymentData->normalized(),
        ]);
        return;
    }

    $clickIdKey = get_postback_click_id_key($config);
    $clickId = $paymentData->getTrackingValue($clickIdKey);
    if ($clickId === null) {
        log_event($webhookLogConfig, 'webhook_postback_skipped', [
            'reason' => 'missing_click_id',
            'clickIdKey' => $clickIdKey,
            'normalized' => $paymentData->normalized(),
            'trackingParams' => $paymentData->trackingParams,
        ]);
        return;
    }

    $identity = $paymentData->postbackIdentity();
    if ($identity === null) {
        log_event($webhookLogConfig, 'webhook_postback_skipped', [
            'reason' => 'missing_postback_identity',
            'clickIdKey' => $clickIdKey,
            'normalized' => $paymentData->normalized(),
        ]);
        return;
    }

    if (was_postback_sent($config, $identity)) {
        log_event($webhookLogConfig, 'webhook_postback_skipped', [
            'reason' => 'duplicate_postback',
            'identity' => $identity,
            'clickId' => $clickId,
            'normalized' => $paymentData->normalized(),
        ]);
        return;
    }

    $template = trim((string)($config['POSTBACK_URL_TEMPLATE'] ?? ''));
    if ($template === '') {
        log_event($webhookLogConfig, 'webhook_postback_skipped', [
            'reason' => 'missing_postback_template',
            'identity' => $identity,
            'clickId' => $clickId,
            'normalized' => $paymentData->normalized(),
        ]);
        return;
    }

    $postbackUrl = render_postback_url_template($template, build_postback_placeholder_values($config, $paymentData));
    $result = send_postback_with_retry($config, $postbackUrl);

    if ($result['ok'] ?? false) {
        mark_postback_sent($config, $identity, [
            'postbackUrl' => $postbackUrl,
            'clickId' => $clickId,
            'normalized' => $paymentData->normalized(),
            'attempts' => $result['attempts'] ?? [],
        ]);

        log_event($webhookLogConfig, 'webhook_postback_sent', [
            'identity' => $identity,
            'clickId' => $clickId,
            'postbackUrl' => $postbackUrl,
            'normalized' => $paymentData->normalized(),
            'attempts' => $result['attempts'] ?? [],
            'finalStatusCode' => $result['finalStatusCode'] ?? null,
            'responseBody' => $result['responseBody'] ?? null,
        ]);
        return;
    }

    $logData = [
        'identity' => $identity,
        'clickId' => $clickId,
        'postbackUrl' => $postbackUrl,
        'normalized' => $paymentData->normalized(),
        'attempts' => $result['attempts'] ?? [],
        'finalStatusCode' => $result['finalStatusCode'] ?? null,
        'finalError' => $result['finalError'] ?? null,
        'responseBody' => $result['responseBody'] ?? null,
    ];

    log_event($webhookLogConfig, 'webhook_postback_failed', $logData);
    log_event($errorLogConfig, 'webhook_postback_failed', $logData);
}
