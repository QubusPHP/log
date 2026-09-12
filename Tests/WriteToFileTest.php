<?php

declare(strict_types=1);

namespace Qubus\Tests\Log;

use League\Flysystem\FilesystemException;
use PHPUnit\Framework\Assert;
use Psr\Log\LogLevel;
use Qubus\Log\Loggers\FileLogger;

use function count;
use function date;
use function end;
use function explode;

class WriteToFileTest extends FileLoggerTestCase
{
    /**
     * @throws FilesystemException
     */
    public function testWritingToFile(): void
    {
        $logger = new FileLogger($this->filesystem, LogLevel::INFO);

        $result = $logger->info('A horse is a horse.');
        Assert::assertNull($result);

        $logs = $this->filesystem->read('info' . '-' . date('Y-m-d') . '.log'); // read the logs into a string

        $log = explode("\n", $logs); // explode the string by newline into an array

        $numberOfLines = count($log); // get the number of indexes in the array
        unset($log[$numberOfLines - 1]); // take off the last line / last index of the array

        $containHorse = false;

        if (str_contains(end($log), 'horse')) {
            $containHorse = true;
        }

        Assert::assertTrue($containHorse);
    }

    /**
     * @throws FilesystemException
     */
    public function testNotWritingToFile(): void
    {
        $logger = new FileLogger($this->filesystem, LogLevel::INFO);

        $result = $logger->debug('A horse is a dog.');
        Assert::assertNull($result);

        Assert::assertFalse($this->filesystem->fileExists('debug-' . date('Y-m-d') . '.log'));
    }

    /**
     * @throws FilesystemException
     */
    public function testWritingArrayToFile(): void
    {
        $logger = new FileLogger($this->filesystem, LogLevel::INFO);

        $horses = [
            'spirit',
            'iron maiden',
            'juniper',
        ];

        $result = $logger->info('A horse is a horse.', $horses);
        Assert::assertNull($result);

        $logs = $this->filesystem->read('info' . '-' . date('Y-m-d') . '.log'); // read the logs into a string

        $containsArray = false;

        if (str_contains($logs, 'spirit')) {
            $containsArray = true;
        }

        Assert::assertTrue($containsArray);
    }
}
