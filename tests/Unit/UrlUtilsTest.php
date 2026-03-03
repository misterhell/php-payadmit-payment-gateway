<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

final class UrlUtilsTest extends TestCase
{
    public function testBuildAbsoluteUrlUsesBaseAndSitePrefix(): void
    {
        $this->assertSame(
            'https://example.com/site/payadmit/webhook.php',
            build_absolute_url('https://example.com', '/site', '/payadmit/webhook.php')
        );
    }

    public function testBuildAbsoluteUrlKeepsAbsoluteUrlUnchanged(): void
    {
        $this->assertSame(
            'https://callback.example/hook',
            build_absolute_url('https://example.com', '/site', 'https://callback.example/hook')
        );
    }

    public function testBuildSitePathAvoidsDoubleSitePrefix(): void
    {
        $this->assertSame('/site/payadmit/webhook.php', build_site_path('/site', '/site/payadmit/webhook.php'));
    }

    public function testAppendQueryParamsPreservesExistingKeys(): void
    {
        $this->assertSame(
            'https://example.com/top7?result=success&click_id=123',
            append_query_params_to_url(
                'https://example.com/top7?result=success',
                ['result' => 'decline', 'click_id' => '123']
            )
        );
    }

    public function testAppendQueryParamsWithPriorityLimitKeepsClickidFirst(): void
    {
        $url = append_query_params_with_priority_limit(
            'https://example.com/top7',
            [
                'sub1' => str_repeat('a', 180),
                'clickid' => 'abc123',
                'sub2' => 'tail',
            ],
            50,
            ['clickid']
        );

        $this->assertSame('https://example.com/top7?clickid=abc123&sub2=tail', $url);
    }

    public function testAppendQueryParamsWithPriorityLimitPreservesExistingQueryKeys(): void
    {
        $url = append_query_params_with_priority_limit(
            'https://example.com/top7?result=success',
            [
                'result' => 'decline',
                'clickid' => 'abc123',
            ],
            256,
            ['clickid']
        );

        $this->assertSame('https://example.com/top7?result=success&clickid=abc123', $url);
    }
}
