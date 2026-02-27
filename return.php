<?php
declare(strict_types=1);

$config = require __DIR__ . '/payadmit/config/variables.php';
require_once __DIR__ . '/payadmit/lib/logger.php';

$query = $_GET;
$normalized = [
    'id' => pick_first_string($query, ['id', 'paymentId', 'payment_id']),
    'referenceId' => pick_first_string($query, ['referenceId', 'reference_id', 'ref']),
    'state' => pick_first_string($query, ['state', 'status']),
    'paymentType' => pick_first_string($query, ['paymentType', 'payment_type']),
    'result' => pick_first_string($query, ['result']),
];

log_event($config, 'return_received', [
    'uri' => (string)($_SERVER['REQUEST_URI'] ?? ''),
    'ip' => get_client_ip(),
    'query' => $query,
    'normalized' => $normalized,
]);

[$statusClass, $statusLabel] = resolve_status($normalized);
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>Payment Result</title>
    <style>
        body { margin: 0; font-family: Arial, sans-serif; background: #f6f8fb; color: #111827; }
        .wrap { max-width: 760px; margin: 50px auto; background: #fff; border-radius: 12px; border: 1px solid #e5e7eb; padding: 24px; }
        .badge { display: inline-block; padding: 7px 12px; border-radius: 999px; font-size: 13px; font-weight: 700; }
        .success { background: #dcfce7; color: #166534; }
        .decline { background: #fee2e2; color: #991b1b; }
        .unknown { background: #f3f4f6; color: #374151; }
        table { width: 100%; border-collapse: collapse; margin-top: 16px; }
        td { border-bottom: 1px solid #f3f4f6; padding: 10px 0; vertical-align: top; }
        td:first-child { width: 180px; color: #6b7280; }
        a { color: #0f766e; text-decoration: none; }
    </style>
</head>
<body>
<div class="wrap">
    <h1>Return Page After Payment</h1>
    <p>Status: <span class="badge <?= h($statusClass) ?>"><?= h($statusLabel) ?></span></p>

    <table>
        <tr>
            <td>Payment ID</td>
            <td><?= h((string)($normalized['id'] ?? '-')) ?></td>
        </tr>
        <tr>
            <td>Reference ID</td>
            <td><?= h((string)($normalized['referenceId'] ?? '-')) ?></td>
        </tr>
        <tr>
            <td>State</td>
            <td><?= h((string)($normalized['state'] ?? '-')) ?></td>
        </tr>
        <tr>
            <td>Payment Type</td>
            <td><?= h((string)($normalized['paymentType'] ?? '-')) ?></td>
        </tr>
        <tr>
            <td>Result</td>
            <td><?= h((string)($normalized['result'] ?? '-')) ?></td>
        </tr>
    </table>

    <p><a href="index.php">Back to landing page</a></p>
</div>
</body>
</html>
<?php

function resolve_status(array $normalized): array
{
    $state = strtoupper(trim((string)($normalized['state'] ?? '')));
    $result = strtoupper(trim((string)($normalized['result'] ?? '')));
    $combined = trim($state . ' ' . $result);

    if ($combined === '') {
        return ['unknown', 'Status is not provided'];
    }

    if (preg_match('/COMPLETED|SUCCESS|APPROVED|OK/', $combined) === 1) {
        return ['success', 'Success'];
    }

    if (preg_match('/DECLINED|FAILED|CANCELED|ERROR/', $combined) === 1) {
        return ['decline', 'Declined'];
    }

    return ['unknown', 'Processing / unknown status'];
}

function pick_first_string(array $source, array $keys): ?string
{
    foreach ($keys as $key) {
        $value = $source[$key] ?? null;
        if (is_string($value) && trim($value) !== '') {
            return $value;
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

function h(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
}
