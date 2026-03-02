<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

final class WebhookPaymentDataTest extends TestCase
{
    public function testWebhookPaymentDataBuildsNormalizedFields(): void
    {
        $payload = [
            'id' => 'pay-1',
            'referenceId' => 'ref-1',
            'state' => 'COMPLETED',
            'paymentType' => 'DEPOSIT',
        ];

        $data = WebhookPaymentData::fromPayload($payload, ['click_id' => 'abc123']);

        $this->assertSame([
            'id' => 'pay-1',
            'referenceId' => 'ref-1',
            'state' => 'COMPLETED',
            'paymentType' => 'DEPOSIT',
        ], $data->normalized());
        $this->assertTrue($data->isSuccessfulDeposit(['COMPLETED']));
        $this->assertSame('abc123', $data->getTrackingValue('click_id'));
    }

    public function testWebhookPaymentDataFallsBackToPayloadForTrackingValue(): void
    {
        $payload = [
            'id' => 'pay-2',
            'referenceId' => 'ref-2',
            'state' => 'COMPLETED',
            'paymentType' => 'DEPOSIT',
            'click_id' => 'payload-click',
        ];

        $data = WebhookPaymentData::fromPayload($payload);

        $this->assertSame('payload-click', $data->getTrackingValue('click_id'));
        $this->assertSame('reference:ref-2', $data->postbackIdentity());
    }
}
