<?php
declare(strict_types=1);

function create_payadmit_payment(array $config, array $payload): array
{
    $apiUrl = (string)($config['PAYADMIT_API_BASE'] ?? '');
    $apiKey = (string)($config['PAYADMIT_API_KEY'] ?? '');

    if ($apiUrl === '' || $apiKey === '') {
        return [
            'ok' => false,
            'status_code' => 0,
            'body' => null,
            'raw_response' => null,
            'error' => 'PAYADMIT_API_BASE or PAYADMIT_API_KEY is empty',
        ];
    }

    if (!function_exists('curl_init')) {
        return [
            'ok' => false,
            'status_code' => 0,
            'body' => null,
            'raw_response' => null,
            'error' => 'cURL extension is not enabled',
        ];
    }

    $jsonPayload = json_encode($payload, JSON_UNESCAPED_SLASHES);
    if ($jsonPayload === false) {
        return [
            'ok' => false,
            'status_code' => 0,
            'body' => null,
            'raw_response' => null,
            'error' => 'Cannot encode request payload to JSON',
        ];
    }

    $ch = curl_init($apiUrl);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => $jsonPayload,
        CURLOPT_HTTPHEADER => [
            'Authorization: Bearer ' . $apiKey,
            'Content-Type: application/json',
            'Accept: application/json',
        ],
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_TIMEOUT => 30,
    ]);

    $rawResponse = curl_exec($ch);
    $curlError = curl_error($ch);
    $statusCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    $decodedBody = null;
    if (is_string($rawResponse) && $rawResponse !== '') {
        $decoded = json_decode($rawResponse, true);
        if (is_array($decoded)) {
            $decodedBody = $decoded;
        }
    }

    return [
        'ok' => $curlError === '' && $statusCode >= 200 && $statusCode < 300 && is_array($decodedBody),
        'status_code' => $statusCode,
        'body' => $decodedBody,
        'raw_response' => $rawResponse,
        'error' => $curlError !== '' ? $curlError : null,
    ];
}
