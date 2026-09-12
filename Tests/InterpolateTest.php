<?php

declare(strict_types=1);

namespace Qubus\Tests\Log;

use League\Flysystem\FilesystemException;
use PHPUnit\Framework\Assert;
use Psr\Log\LogLevel;
use Qubus\Log\Logger;
use Qubus\Log\Loggers\FileLogger;
use SplObjectStorage;

use function date;

class InterpolateTest extends FileLoggerTestCase
{
    /**
     * @throws FilesystemException
     */
    public function testInterpolate(): void
    {
        $logger = new FileLogger($this->filesystem, LogLevel::INFO);

        $values = [
            'animal' => 'cat',
        ];

        $logger->info('A horse is a {animal}.', $values);

        $logs = $this->filesystem->read('info' . '-' . date('Y-m-d') . '.log'); // read the logs into a string

        $containsCat = false;

        if (str_contains($logs, 'cat')) {
            $containsCat = true;
        }

        Assert::assertTrue($containsCat);
    }

    /**
     * @throws FilesystemException
     */
    public function testInterpolateWithSplObjectStorage(): void
    {
        $storage = new SplObjectStorage();

        $storage[new FileLogger($this->filesystem, LogLevel::INFO)] = null;

        $logger = new Logger($storage);

        $values = [
            'animal' => 'dog',
        ];

        $logger->info('A pig is a {animal}.', $values);

        $logs = $this->filesystem->read('info' . '-' . date('Y-m-d') . '.log'); // read the logs into a string

        $containsDog = false;

        if (str_contains($logs, 'dog')) {
            $containsDog = true;
        }

        Assert::assertTrue($containsDog);
    }
}
