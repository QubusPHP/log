<?php

declare(strict_types=1);

namespace Qubus\Tests\Log;

use League\Flysystem\Filesystem;
use League\Flysystem\Local\LocalFilesystemAdapter;
use PHPUnit\Framework\TestCase;

abstract class FileLoggerTestCase extends TestCase
{
    protected Filesystem $filesystem;
    protected string $directory;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir() . '/qubus-log-' . bin2hex(random_bytes(8));
        $this->filesystem = new Filesystem(new LocalFilesystemAdapter($this->directory));
    }

    protected function tearDown(): void
    {
        if (is_dir($this->directory)) {
            $this->filesystem->deleteDirectory('');
        }
    }
}
