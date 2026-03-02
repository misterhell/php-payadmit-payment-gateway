<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

final class PostbackSenderTest extends TestCase
{
    public function testRenderPostbackUrlTemplateInjectsEncodedValues(): void
    {
        $url = render_postback_url_template(
            'http://desobest.com/c57vl5k.php?cnv_id={click_id}&payout=35&cnv_status=sale&sub1={sub1}',
            [
                'click_id' => 'click 123',
                'sub1' => 'hello/world',
            ]
        );

        $this->assertSame(
            'http://desobest.com/c57vl5k.php?cnv_id=click%20123&payout=35&cnv_status=sale&sub1=hello%2Fworld',
            $url
        );
    }

    public function testBuildPostbackPlaceholderValuesIncludesTrackingAndNormalizedFields(): void
    {
        $config = [
            'POSTBACK_CLICK_ID_KEY' => 'clickid',
        ];
        $paymentData = WebhookPaymentData::fromPayload([
            'id' => 'pay-3',
            'referenceId' => 'ref-3',
            'state' => 'COMPLETED',
            'paymentType' => 'DEPOSIT',
        ], [
            'clickid' => 'abc123',
            'sub1' => 'sub-value',
        ]);

        $values = build_postback_placeholder_values($config, $paymentData);

        $this->assertSame('abc123', $values['clickid']);
        $this->assertSame('abc123', $values['click_id']);
        $this->assertSame('ref-3', $values['reference_id']);
        $this->assertSame('pay-3', $values['payment_id']);
        $this->assertSame('sub-value', $values['sub1']);
    }

    public function testGetPostbackRetryDelaysFallsBackToDefaultSequence(): void
    {
        $this->assertSame([1, 2, 5], get_postback_retry_delays([]));
        $this->assertSame([1, 2, 5], get_postback_retry_delays(['POSTBACK_RETRY_DELAYS' => 'broken']));
        $this->assertSame([3, 7], get_postback_retry_delays(['POSTBACK_RETRY_DELAYS' => [3, '7', -1, 'x']]));
    }
}
