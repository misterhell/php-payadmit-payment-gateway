<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

final class WebhookQueryTrackingTest extends TestCase
{
    public function testCollectQueryTrackingParamsKeepsScalarQueryValues(): void
    {
        $this->assertSame([
            'clickid' => 'abc123',
            'sub1' => 'test',
        ], collect_query_tracking_params([
            'clickid' => 'abc123',
            'sub1' => 'test',
            'empty' => '   ',
            'array' => ['skip'],
        ]));
    }
}
