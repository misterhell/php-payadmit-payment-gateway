<?php
declare(strict_types=1);

function was_postback_sent(array $config, ?string $identity): bool
{
    if (!is_string($identity) || $identity === '') {
        return false;
    }

    return is_file(get_postback_store_file($config, $identity));
}

function mark_postback_sent(array $config, string $identity, array $payload): void
{
    if ($identity === '') {
        return;
    }

    $storeDir = get_postback_store_dir($config);
    if (!is_dir($storeDir)) {
        mkdir($storeDir, 0750, true);
    }

    $data = [
        'savedAt' => gmdate('Y-m-d\TH:i:s\Z'),
        'identity' => $identity,
        'payload' => $payload,
    ];

    $json = json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    if ($json === false) {
        return;
    }

    file_put_contents(get_postback_store_file($config, $identity), $json, LOCK_EX);
}

function get_postback_store_file(array $config, string $identity): string
{
    return get_postback_store_dir($config) . '/' . hash('sha256', $identity) . '.json';
}

function get_postback_store_dir(array $config): string
{
    return (string)($config['POSTBACK_STORE_DIR'] ?? (__DIR__ . '/../storage/postbacks'));
}
