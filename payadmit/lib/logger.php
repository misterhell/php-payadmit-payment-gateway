<?php
declare(strict_types=1);

function log_event(array $config, string $event, array $data = []): void
{
    $baseLogPath = (string)($config['LOG_PATH'] ?? (__DIR__ . '/../logs/payadmit.log'));
    $logPath = resolve_daily_log_path($baseLogPath);
    $logDir = dirname($logPath);

    if (!is_dir($logDir)) {
        mkdir($logDir, 0750, true);
    }

    $entry = [
        'timestamp' => gmdate('Y-m-d\TH:i:s\Z'),
        'event' => $event,
        'data' => sanitize_for_log($data),
    ];

    $json = json_encode($entry, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    if ($json === false) {
        $json = sprintf(
            '{"timestamp":"%s","event":"logger_json_encode_error"}',
            gmdate('Y-m-d\TH:i:s\Z')
        );
    }

    file_put_contents($logPath, $json . PHP_EOL, FILE_APPEND | LOCK_EX);
}

function with_log_path(array $config, string $pathKey): array
{
    $path = (string)($config[$pathKey] ?? '');
    if ($path === '') {
        return $config;
    }

    $updated = $config;
    $updated['LOG_PATH'] = $path;

    return $updated;
}

function resolve_daily_log_path(string $baseLogPath): string
{
    $dateSuffix = gmdate('Y-m-d');
    $pathInfo = pathinfo($baseLogPath);

    $dir = $pathInfo['dirname'] ?? '.';
    $filename = $pathInfo['filename'] ?? 'payadmit';
    $extension = isset($pathInfo['extension']) ? '.' . $pathInfo['extension'] : '';

    return $dir . '/' . $filename . '-' . $dateSuffix . $extension;
}

function sanitize_for_log(mixed $value): mixed
{
    if (is_array($value)) {
        $sanitized = [];

        foreach ($value as $key => $item) {
            $keyString = is_string($key) ? $key : (string)$key;
            if (should_redact_key($keyString)) {
                $sanitized[$key] = '[REDACTED]';
                continue;
            }

            $sanitized[$key] = sanitize_for_log($item);
        }

        return $sanitized;
    }

    if (is_string($value)) {
        return truncate_string($value);
    }

    return $value;
}

function should_redact_key(string $key): bool
{
    $lowerKey = strtolower($key);
    $sensitivePatterns = [
        'authorization',
        'api_key',
        'apikey',
        'secret',
        'password',
        'token',
        'cardnumber',
        'cardsecuritycode',
        'expiry',
    ];

    foreach ($sensitivePatterns as $pattern) {
        if (str_contains($lowerKey, $pattern)) {
            return true;
        }
    }

    return false;
}

function truncate_string(string $value, int $maxLength = 4000): string
{
    if (strlen($value) <= $maxLength) {
        return $value;
    }

    return substr($value, 0, $maxLength) . '...[TRUNCATED]';
}
