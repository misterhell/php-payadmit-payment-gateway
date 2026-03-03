<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

final class WebhookQueryTrackingTest extends TestCase
{
    public function testCollectQueryTrackingParamsKeepsOnlyConfiguredKeys(): void
    {
        $config = [
            'FORWARDED_PARAM_KEYS' => ['clickid', 'sub1'],
        ];

        $this->assertSame([
            'clickid' => 'abc123',
            'sub1' => 'test',
        ], collect_query_tracking_params($config, [
            'clickid' => 'abc123',
            'sub1' => 'test',
            'sub2' => 'skip',
            'empty' => '   ',
            'array' => ['skip'],
        ]));
    }
}
