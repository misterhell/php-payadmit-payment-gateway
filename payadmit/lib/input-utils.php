<?php
declare(strict_types=1);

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

function build_reference_id(array $forwardedParams): string
{
    $clickId = trim((string)($forwardedParams['clickid'] ?? $forwardedParams['click_id'] ?? ''));
    if ($clickId !== '') {
        $sanitized = preg_replace('/[^A-Za-z0-9_.-]+/', '_', $clickId);
        $sanitized = is_string($sanitized) ? trim($sanitized, '._-') : '';

        if ($sanitized !== '') {
            $timestamp = gmdate('Ymd_His');
            $maxClickIdLength = 128 - 1 - strlen($timestamp);
            $prefix = substr($sanitized, 0, max(1, $maxClickIdLength));

            return $prefix . '_' . $timestamp;
        }
    }

    return sprintf('landing_%s_%s', gmdate('Ymd_His'), bin2hex(random_bytes(3)));
}

function collect_forwarded_query_params(array $config, array $queryParams, mixed $forwardFromPost): array
{
    $params = [];
    $allowedKeys = get_allowed_forward_param_keys($config);
    if ($allowedKeys === []) {
        return $params;
    }

    foreach ($queryParams as $key => $value) {
        if (is_array($value)) {
            continue;
        }
        add_forward_param($params, (string)$key, $value, $allowedKeys);
    }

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
