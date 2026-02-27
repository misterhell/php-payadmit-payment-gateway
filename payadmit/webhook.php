<?php
declare(strict_types=1);

$config = require __DIR__ . '/config/variables.php';
require_once __DIR__ . '/lib/logger.php';

header('Content-Type: application/json; charset=utf-8');

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    log_event($config, 'webhook_non_post', [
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
    log_event($config, 'webhook_invalid_json', [
        'ip' => get_client_ip(),
        'headers' => collect_headers(),
        'jsonError' => json_last_error_msg(),
        'rawBody' => (string)$rawBody,
    ]);

    http_response_code(200);
    echo json_encode(['ok' => true], JSON_UNESCAPED_SLASHES);
    exit;
}

$normalized = [
    'id' => pick_nested_value($decodedBody, [['id'], ['result', 'id'], ['data', 'id']]),
    'referenceId' => pick_nested_value($decodedBody, [['referenceId'], ['result', 'referenceId'], ['data', 'referenceId']]),
    'state' => pick_nested_value($decodedBody, [['state'], ['status'], ['result', 'state'], ['data', 'state']]),
    'paymentType' => pick_nested_value($decodedBody, [['paymentType'], ['result', 'paymentType'], ['data', 'paymentType']]),
];

log_event($config, 'webhook_received', [
    'ip' => get_client_ip(),
    'headers' => collect_headers(),
    'normalized' => $normalized,
    'payload' => $decodedBody,
]);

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
