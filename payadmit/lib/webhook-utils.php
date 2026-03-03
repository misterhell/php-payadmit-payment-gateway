<?php
declare(strict_types=1);

require_once __DIR__ . '/input-utils.php';

function collect_query_tracking_params(array $config, array $queryParams): array
{
    return collect_forwarded_query_params($config, $queryParams, null);
}
