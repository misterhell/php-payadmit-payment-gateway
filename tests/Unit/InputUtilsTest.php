<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

final class InputUtilsTest extends TestCase
{
    public function testResolveAmountUsesPositivePostValue(): void
    {
        $this->assertSame(12.5, resolve_amount('12.5', 10.0));
    }

    public function testResolveAmountFallsBackOnInvalidValue(): void
    {
        $this->assertSame(10.0, resolve_amount('-1', 10.0));
    }

    public function testResolveCurrencyFallsBackOnInvalidInput(): void
    {
        $this->assertSame('PLN', resolve_currency('bad-value', 'PLN'));
    }

    public function testResolveEmailFallsBackOnInvalidInput(): void
    {
        $this->assertSame('customer@example.com', resolve_email('not-an-email', 'customer@example.com'));
    }

    public function testCollectForwardedQueryParamsKeepsOnlyWhitelistedKeys(): void
    {
        $config = [
            'FORWARDED_PARAM_KEYS' => ['clickid', 'click_id', 'sub1'],
        ];

        $result = collect_forwarded_query_params(
            $config,
            ['clickid' => 'abc123', 'click_id' => 'abc', 'ignored' => 'nope'],
            ['sub1' => 'hello', 'ignored2' => 'skip']
        );

        $this->assertSame(['clickid' => 'abc123', 'click_id' => 'abc', 'sub1' => 'hello'], $result);
    }
}
