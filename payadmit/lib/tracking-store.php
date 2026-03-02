<?php
declare(strict_types=1);

function store_tracking_context(array $config, string $referenceId, array $trackingParams): void
{
    if ($referenceId === '' || $trackingParams === []) {
        return;
    }

    $storeDir = get_tracking_store_dir($config);
    if (!is_dir($storeDir)) {
        mkdir($storeDir, 0750, true);
    }

    $payload = [
        'savedAt' => gmdate('Y-m-d\TH:i:s\Z'),
        'referenceId' => $referenceId,
        'trackingParams' => $trackingParams,
    ];

    $json = json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    if ($json === false) {
        return;
    }

    file_put_contents(get_tracking_store_file($config, $referenceId), $json, LOCK_EX);
}

function load_tracking_context(array $config, ?string $referenceId): array
{
    if (!is_string($referenceId) || $referenceId === '') {
        return [];
    }

    $file = get_tracking_store_file($config, $referenceId);
    if (!is_file($file)) {
        return [];
    }

    $raw = file_get_contents($file);
    if (!is_string($raw) || $raw === '') {
        return [];
    }

    $decoded = json_decode($raw, true);
    if (!is_array($decoded)) {
        return [];
    }

    $trackingParams = $decoded['trackingParams'] ?? null;
    return is_array($trackingParams) ? $trackingParams : [];
}

function get_tracking_store_file(array $config, string $referenceId): string
{
    return get_tracking_store_dir($config) . '/' . hash('sha256', $referenceId) . '.json';
}

function get_tracking_store_dir(array $config): string
{
    return (string)($config['TRACKING_STORE_DIR'] ?? (__DIR__ . '/../storage/tracking'));
}
