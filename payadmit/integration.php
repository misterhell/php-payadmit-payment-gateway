<?php
declare(strict_types=1);

require_once __DIR__ . '/lib/input-utils.php';
require_once __DIR__ . '/lib/url-utils.php';

function payadmit_config(): array
{
    static $config = null;

    if ($config === null) {
        $loaded = require __DIR__ . '/config/variables.php';
        $config = is_array($loaded) ? $loaded : [];
    }

    return $config;
}

function payadmit_create_payment_path(?array $config = null): string
{
    if ($config === null) {
        $config = payadmit_config();
    }

    return build_site_path(
        (string)($config['SITE_BASE_PATH'] ?? ''),
        (string)($config['CREATE_PAYMENT_PATH'] ?? '/payadmit/create-payment.php')
    );
}

function payadmit_amount_label(?array $config = null): string
{
    if ($config === null) {
        $config = payadmit_config();
    }

    $amount = number_format((float)($config['PAYMENT_AMOUNT'] ?? 0), 2, '.', '');
    $currency = (string)($config['PAYMENT_CURRENCY'] ?? 'EUR');

    return trim($amount . ' ' . $currency);
}

function payadmit_render_forward_query_inputs(?array $queryParams = null, ?array $config = null): void
{
    if ($queryParams === null) {
        $queryParams = $_GET;
    }

    if ($config === null) {
        $config = payadmit_config();
    }

    $forwardedQueryParams = collect_forwarded_query_params($config, $queryParams, null);

    foreach ($forwardedQueryParams as $key => $value) {
        echo '<input type="hidden" name="forward_query['
            . htmlspecialchars($key, ENT_QUOTES, 'UTF-8')
            . ']" value="'
            . htmlspecialchars($value, ENT_QUOTES, 'UTF-8')
            . '">' . PHP_EOL;
    }
}
