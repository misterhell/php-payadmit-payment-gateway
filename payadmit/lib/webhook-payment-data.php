<?php
declare(strict_types=1);

final class WebhookPaymentData
{
    public ?string $id;
    public ?string $referenceId;
    public ?string $state;
    public ?string $paymentType;
    public array $trackingParams;
    public array $payload;

    public function __construct(
        ?string $id,
        ?string $referenceId,
        ?string $state,
        ?string $paymentType,
        array $trackingParams,
        array $payload
    ) {
        $this->id = $id;
        $this->referenceId = $referenceId;
        $this->state = $state;
        $this->paymentType = $paymentType;
        $this->trackingParams = $trackingParams;
        $this->payload = $payload;
    }

    public static function fromPayload(array $payload, array $trackingParams = []): self
    {
        return new self(
            self::pickNestedScalar($payload, [['id'], ['result', 'id'], ['data', 'id']]),
            self::pickNestedScalar($payload, [['referenceId'], ['result', 'referenceId'], ['data', 'referenceId']]),
            self::pickNestedScalar($payload, [['state'], ['status'], ['result', 'state'], ['data', 'state']]),
            self::pickNestedScalar($payload, [['paymentType'], ['result', 'paymentType'], ['data', 'paymentType']]),
            sanitize_tracking_params($trackingParams),
            $payload,
        );
    }

    public function normalized(): array
    {
        return [
            'id' => $this->id,
            'referenceId' => $this->referenceId,
            'state' => $this->state,
            'paymentType' => $this->paymentType,
        ];
    }

    public function isSuccessfulDeposit(array $successStates): bool
    {
        $state = strtoupper(trim((string)$this->state));
        $paymentType = strtoupper(trim((string)$this->paymentType));

        return $paymentType === 'DEPOSIT' && in_array($state, normalize_state_list($successStates), true);
    }

    public function getTrackingValue(string $key): ?string
    {
        $normalizedKey = trim($key);
        if ($normalizedKey === '') {
            return null;
        }

        if (isset($this->trackingParams[$normalizedKey]) && is_scalar($this->trackingParams[$normalizedKey])) {
            $value = trim((string)$this->trackingParams[$normalizedKey]);
            return $value !== '' ? $value : null;
        }

        $directValue = $this->payload[$normalizedKey] ?? null;
        if (is_scalar($directValue)) {
            $value = trim((string)$directValue);
            return $value !== '' ? $value : null;
        }

        return null;
    }

    public function postbackIdentity(): ?string
    {
        $referenceId = trim((string)$this->referenceId);
        if ($referenceId !== '') {
            return 'reference:' . $referenceId;
        }

        $id = trim((string)$this->id);
        if ($id !== '') {
            return 'payment:' . $id;
        }

        return null;
    }

    private static function pickNestedScalar(array $source, array $paths): ?string
    {
        foreach ($paths as $path) {
            $current = $source;
            $found = true;

            foreach ($path as $segment) {
                if (!is_array($current) || !array_key_exists($segment, $current)) {
                    $found = false;
                    break;
                }

                $current = $current[$segment];
            }

            if ($found && (is_string($current) || is_numeric($current) || is_bool($current))) {
                $value = trim((string)$current);
                return $value !== '' ? $value : null;
            }
        }

        return null;
    }
}

function sanitize_tracking_params(array $trackingParams): array
{
    $sanitized = [];

    foreach ($trackingParams as $key => $value) {
        if (!is_string($key) || !is_scalar($value)) {
            continue;
        }

        $normalizedKey = trim($key);
        $normalizedValue = trim((string)$value);
        if ($normalizedKey === '' || $normalizedValue === '') {
            continue;
        }

        $sanitized[$normalizedKey] = $normalizedValue;
    }

    return $sanitized;
}

function normalize_state_list(array $states): array
{
    $normalized = [];

    foreach ($states as $state) {
        if (!is_string($state)) {
            continue;
        }

        $value = strtoupper(trim($state));
        if ($value === '') {
            continue;
        }

        $normalized[] = $value;
    }

    return array_values(array_unique($normalized));
}
