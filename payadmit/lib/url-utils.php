<?php
declare(strict_types=1);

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

    $merged = $existing + $params;
    return rebuild_url_with_query($parts, $merged);
}

function append_query_params_with_priority_limit(string $url, array $params, int $maxLength, array $priorityKeys = []): string
{
    if ($params === [] || $maxLength <= 0) {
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

    $priorityLookup = [];
    foreach ($priorityKeys as $key) {
        if (!is_string($key)) {
            continue;
        }

        $trimmedKey = trim($key);
        if ($trimmedKey === '') {
            continue;
        }

        $priorityLookup[$trimmedKey] = true;
    }

    $orderedParams = [];
    foreach ($params as $key => $value) {
        if (!is_string($key)) {
            continue;
        }

        if (array_key_exists($key, $existing)) {
            continue;
        }

        if (isset($priorityLookup[$key])) {
            $orderedParams[$key] = $value;
        }
    }

    foreach ($params as $key => $value) {
        if (!is_string($key)) {
            continue;
        }

        if (array_key_exists($key, $existing) || isset($priorityLookup[$key])) {
            continue;
        }

        $orderedParams[$key] = $value;
    }

    $merged = $existing;
    foreach ($orderedParams as $key => $value) {
        $candidate = $merged;
        $candidate[$key] = $value;

        $candidateUrl = rebuild_url_with_query($parts, $candidate);
        if (strlen($candidateUrl) > $maxLength) {
            continue;
        }

        $merged = $candidate;
    }

    return rebuild_url_with_query($parts, $merged);
}

function rebuild_url_with_query(array $parts, array $queryParams): string
{
    $query = http_build_query($queryParams, '', '&', PHP_QUERY_RFC3986);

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
