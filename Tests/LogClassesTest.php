<?php

declare(strict_types=1);

namespace Qubus\Tests\Log;

use League\Flysystem\FilesystemException;
use PHPUnit\Framework\Assert;
use Psr\Log\LogLevel;
use Qubus\Log\Filename;
use Qubus\Log\Format;
use Qubus\Log\LogFilename;
use Qubus\Log\LogFormat;
use Qubus\Log\Loggers\FileLogger;

use function count;
use function date;
use function end;
use function explode;

class LogClassesTest extends FileLoggerTestCase
{
    /**
     * @throws FilesystemException
     */
    public function testSpecifyingLogClasses(): void
    {
        $logger = new FileLogger($this->filesystem, LogLevel::DEBUG);

        $logFilename = new LogFilename();
        $logFormat = new LogFormat();

        Assert::assertInstanceOf(Filename::class, $logFilename);
        Assert::assertInstanceOf(Format::class, $logFormat);

        $logger->setLogFilename($logFilename);
        $logger->setLogFormat($logFormat);

        $result = $logger->debug('A horse is a dog.');
        Assert::assertNull($result);

        $logs = $this->filesystem->read('debug' . '-' . date('Y-m-d') . '.log'); // read the logs into a string

        Assert::assertStringContainsString('[DEBUG] A horse is a dog.', $logs);
    }
}
