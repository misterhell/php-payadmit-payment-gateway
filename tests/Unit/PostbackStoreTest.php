<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

final class PostbackStoreTest extends TestCase
{
    private array $tmpDirs = [];

    protected function tearDown(): void
    {
        foreach ($this->tmpDirs as $dir) {
            $this->removeDir($dir);
        }

        $this->tmpDirs = [];
    }

    public function testPostbackStoreMarksIdentityAsSent(): void
    {
        $tmpDir = $this->makeTmpDir('payadmit-postback-test-');
        $config = [
            'POSTBACK_STORE_DIR' => $tmpDir,
        ];

        $this->assertFalse(was_postback_sent($config, 'reference:ref-1'));

        mark_postback_sent($config, 'reference:ref-1', ['ok' => true]);

        $this->assertTrue(was_postback_sent($config, 'reference:ref-1'));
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
