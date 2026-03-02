<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

final class LoggerTest extends TestCase
{
    private array $tmpDirs = [];

    protected function tearDown(): void
    {
        foreach ($this->tmpDirs as $dir) {
            $this->removeDir($dir);
        }

        $this->tmpDirs = [];
    }

    public function testLoggerWritesToDailyFile(): void
    {
        $tmpDir = $this->makeTmpDir('payadmit-log-test-');
        $config = [
            'LOG_PATH' => $tmpDir . '/payment.log',
        ];

        log_event($config, 'test_event', ['ok' => true]);

        $expectedFile = $tmpDir . '/payment-' . gmdate('Y-m-d') . '.log';
        $this->assertFileExists($expectedFile);

        $content = file_get_contents($expectedFile);
        $this->assertIsString($content);
        $this->assertStringContainsString('"event":"test_event"', $content);
    }

    public function testWithLogPathOverridesDefaultLogPath(): void
    {
        $config = [
            'LOG_PATH' => '/tmp/default.log',
            'PAYMENT_LOG_PATH' => '/tmp/payment.log',
        ];

        $updated = with_log_path($config, 'PAYMENT_LOG_PATH');

        $this->assertSame('/tmp/payment.log', $updated['LOG_PATH']);
    }

    private function makeTmpDir(string $prefix): string
    {
        $dir = sys_get_temp_dir() . '/' . $prefix . bin2hex(random_bytes(4));
        mkdir($dir, 0777, true);
        $this->tmpDirs[] = $dir;

        return $dir;
    }

    private function removeDir(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }

        $items = scandir($dir);
        if (!is_array($items)) {
            return;
        }

        foreach ($items as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }

            $path = $dir . '/' . $item;
            if (is_dir($path)) {
                $this->removeDir($path);
                continue;
            }

            @unlink($path);
        }

        @rmdir($dir);
    }
}
