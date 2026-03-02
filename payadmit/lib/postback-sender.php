<?php
declare(strict_types=1);

require_once __DIR__ . '/webhook-payment-data.php';

function is_postback_enabled(array $config): bool
{
    return (bool)($config['POSTBACK_ENABLED'] ?? false);
}

function get_postback_click_id_key(array $config): string
{
    $key = trim((string)($config['POSTBACK_CLICK_ID_KEY'] ?? 'clickid'));
    return $key !== '' ? $key : 'clickid';
}

function get_postback_success_states(array $config): array
{
    $states = $config['POSTBACK_SUCCESS_STATES'] ?? ['COMPLETED'];
    return is_array($states) ? normalize_state_list($states) : ['COMPLETED'];
}

function get_postback_retry_delays(array $config): array
{
    $delays = $config['POSTBACK_RETRY_DELAYS'] ?? [1, 2, 5];
    if (!is_array($delays)) {
        return [1, 2, 5];
    }

    $normalized = [];
    foreach ($delays as $delay) {
        if (!is_numeric($delay)) {
            continue;
        }

        $seconds = (int)$delay;
        if ($seconds < 0) {
            continue;
        }

        $normalized[] = $seconds;
    }

    return $normalized !== [] ? $normalized : [1, 2, 5];
}

function get_postback_timeout_seconds(array $config): int
{
    $timeout = (int)($config['POSTBACK_TIMEOUT_SECONDS'] ?? 10);
    return $timeout > 0 ? $timeout : 10;
}

function build_postback_placeholder_values(array $config, WebhookPaymentData $paymentData): array
{
    $values = $paymentData->trackingParams;
    $clickId = $paymentData->getTrackingValue(get_postback_click_id_key($config)) ?? '';
    $values['clickid'] = $clickId;
    $values['click_id'] = $clickId;
    $values['reference_id'] = $paymentData->referenceId ?? '';
    $values['payment_id'] = $paymentData->id ?? '';
    $values['state'] = $paymentData->state ?? '';
    $values['payment_type'] = $paymentData->paymentType ?? '';

    return $values;
}

function render_postback_url_template(string $template, array $values): string
{
    return (string)preg_replace_callback('/\{([A-Za-z0-9_.-]+)\}/', static function (array $matches) use ($values): string {
        $key = $matches[1] ?? '';
        $value = $values[$key] ?? '';
        if (!is_scalar($value)) {
            return '';
        }

        return rawurlencode(trim((string)$value));
    }, $template);
}

function send_postback_with_retry(array $config, string $url): array
{
    $attempts = [];
    $delays = get_postback_retry_delays($config);
    $timeout = get_postback_timeout_seconds($config);
    $totalAttempts = count($delays) + 1;

    for ($attempt = 1; $attempt <= $totalAttempts; $attempt++) {
        $response = send_postback_request($url, $timeout);
        $attempts[] = [
            'attempt' => $attempt,
            'statusCode' => $response['status_code'],
            'error' => $response['error'],
            'responseBody' => $response['response_body'],
        ];

        if (($response['status_code'] ?? 0) >= 200 && ($response['status_code'] ?? 0) < 300) {
            return [
                'ok' => true,
                'attempts' => $attempts,
                'finalStatusCode' => $response['status_code'],
                'finalError' => null,
                'responseBody' => $response['response_body'],
            ];
        }

        if ($attempt <= count($delays)) {
            sleep($delays[$attempt - 1]);
        }
    }

    $lastAttempt = $attempts[count($attempts) - 1] ?? null;

    return [
        'ok' => false,
        'attempts' => $attempts,
        'finalStatusCode' => $lastAttempt['statusCode'] ?? 0,
        'finalError' => $lastAttempt['error'] ?? 'Unknown postback error',
        'responseBody' => $lastAttempt['responseBody'] ?? null,
    ];
}

function send_postback_request(string $url, int $timeoutSeconds): array
{
    $ch = curl_init($url);
    if ($ch === false) {
        return [
            'status_code' => 0,
            'error' => 'Failed to initialize cURL for postback',
            'response_body' => null,
        ];
    }

    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => '',
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => $timeoutSeconds,
        CURLOPT_TIMEOUT => $timeoutSeconds,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_HTTPHEADER => [
            'Content-Length: 0',
            'User-Agent: PayAdmitWebhookPostback/1.0',
        ],
    ]);

    $responseBody = curl_exec($ch);
    $statusCode = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    $error = curl_error($ch);
    curl_close($ch);

    return [
        'status_code' => $statusCode,
        'error' => $error !== '' ? $error : null,
        'response_body' => is_string($responseBody) ? $responseBody : null,
    ];
}
