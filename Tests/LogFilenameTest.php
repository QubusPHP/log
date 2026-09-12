<?php

declare(strict_types=1);

namespace Qubus\Tests\Log;

use League\Flysystem\FilesystemException;
use PHPUnit\Framework\Assert;
use Psr\Log\LogLevel;
use Qubus\Log\LogFilename;
use Qubus\Log\Loggers\FileLogger;

use function count;
use function date;
use function end;
use function explode;

class LogFilenameTest extends FileLoggerTestCase
{
    public function testCreateFilename(): void
    {
        $logFile = new LogFilename();
        $expectedResult = 'info' . '-' . date('Y-m-d') . '.log';
        $result = $logFile->create('info', 'Y-m-d', 'log');
        Assert::assertEquals($expectedResult, $result);
    }

    /**
     * @throws FilesystemException
     */
    public function testSettingPropertiesInLogger(): void
    {
        $logger = new FileLogger($this->filesystem, LogLevel::INFO);
        $logger->setFilenameFormat('Y-m-d');
        $logger->setFilenameExtension('log');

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
}
