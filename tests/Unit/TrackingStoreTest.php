<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

final class TrackingStoreTest extends TestCase
{
    private array $tmpDirs = [];

    protected function tearDown(): void
    {
        foreach ($this->tmpDirs as $dir) {
            $this->removeDir($dir);
        }

        $this->tmpDirs = [];
    }

    public function testTrackingStorePersistsAndLoadsParamsByReferenceId(): void
    {
        $tmpDir = $this->makeTmpDir('payadmit-track-test-');
        $config = [
            'TRACKING_STORE_DIR' => $tmpDir,
        ];

        store_tracking_context($config, 'ref-123', ['click_id' => 'abc123']);
        $loaded = load_tracking_context($config, 'ref-123');

        $this->assertSame(['click_id' => 'abc123'], $loaded);
    }

    public function testTrackingStoreReturnsEmptyArrayForUnknownReference(): void
    {
        $tmpDir = $this->makeTmpDir('payadmit-track-test-');
        $config = [
            'TRACKING_STORE_DIR' => $tmpDir,
        ];

        $this->assertSame([], load_tracking_context($config, 'missing-ref'));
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
