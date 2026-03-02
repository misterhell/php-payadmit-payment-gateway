<?php
declare(strict_types=1);

require_once __DIR__ . '/payadmit/lib/logger.php';

$logConfig = with_log_path([
    'LOG_PATH' => __DIR__ . '/payadmit/logs/test-postback.log',
], 'LOG_PATH');

$request = [
    'timestamp' => gmdate('Y-m-d\TH:i:s\Z'),
    'method' => (string)($_SERVER['REQUEST_METHOD'] ?? 'GET'),
    'uri' => (string)($_SERVER['REQUEST_URI'] ?? ''),
    'query' => $_GET,
    'post' => $_POST,
    'headers' => collect_headers(),
    'rawBody' => (string)file_get_contents('php://input'),
    'ip' => get_client_ip(),
];

log_event($logConfig, 'test_postback_received', $request);

$acceptHeader = strtolower((string)($_SERVER['HTTP_ACCEPT'] ?? ''));
$wantsJson = str_contains($acceptHeader, 'application/json')
    || strtolower((string)($_GET['format'] ?? '')) === 'json';

if ($wantsJson) {
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode([
        'ok' => true,
        'message' => 'Test postback received',
        'request' => $request,
    ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>Test Postback Receiver</title>
    <style>
        body { font-family: Arial, sans-serif; background: #f5f7fb; color: #111827; margin: 0; }
        .wrap { max-width: 820px; margin: 40px auto; padding: 24px; }
        .card { background: #fff; border: 1px solid #dbe1ea; border-radius: 12px; padding: 20px; }
        h1 { margin-top: 0; font-size: 28px; }
        p { color: #4b5563; }
        pre { white-space: pre-wrap; word-break: break-word; font-family: Menlo, Monaco, monospace; font-size: 13px; background: #f8fafc; border: 1px solid #dbe1ea; border-radius: 10px; padding: 14px; }
        code { font-family: Menlo, Monaco, monospace; }
    </style>
</head>
<body>
<div class="wrap">
    <div class="card">
        <h1>Test Postback Receiver</h1>
        <p>This page only receives incoming requests and writes them to <code>payadmit/logs/test-postback-YYYY-MM-DD.log</code>.</p>
        <p>Use it as a test destination for your postback URL.</p>
        <pre><?= htmlspecialchars(json_encode([
            'ok' => true,
            'message' => 'Test postback received',
            'request' => $request,
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8') ?></pre>
    </div>
</div>
</body>
</html>
<?php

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
