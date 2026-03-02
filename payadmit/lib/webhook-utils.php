<?php
declare(strict_types=1);

function collect_query_tracking_params(array $queryParams): array
{
    $trackingParams = [];

    foreach ($queryParams as $key => $value) {
        if (!is_string($key) || !is_scalar($value)) {
            continue;
        }

        $normalizedKey = trim($key);
        $normalizedValue = trim((string)$value);
        if ($normalizedKey === '' || $normalizedValue === '') {
            continue;
        }

        $trackingParams[$normalizedKey] = $normalizedValue;
    }

    return $trackingParams;
}
