<?php

/**
 * Qubus\Log
 *
 * @link       https://github.com/QubusPHP/log
 * @copyright  2020
 * @author     Joshua Parker <joshua@joshuaparker.dev>
 * @license    https://opensource.org/licenses/mit-license.php MIT License
 */

declare(strict_types=1);

namespace Qubus\Tests\Log;

use PHPUnit\Framework\Assert;
use Psr\Log\AbstractLogger;
use Psr\Log\LoggerInterface;
use Psr\Log\LogLevel;
use Qubus\Log\Loggers\FileLogger;

class LoggerImplementationTest extends FileLoggerTestCase
{
    public function testIfItImplementsPsrThree(): void
    {
        $logger = new FileLogger($this->filesystem, LogLevel::INFO);
        Assert::assertInstanceOf(LoggerInterface::class, $logger);
        Assert::assertInstanceOf(AbstractLogger::class, $logger);
    }
}
