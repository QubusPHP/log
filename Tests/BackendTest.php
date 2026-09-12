<?php

declare(strict_types=1);

namespace Qubus\Tests\Log;

use InvalidArgumentException;
use PDO;
use PHPUnit\Framework\Attributes\DataProvider;
use Psr\Log\AbstractLogger;
use Psr\Log\InvalidArgumentException as InvalidLevel;
use Qubus\Log\Filename;
use Qubus\Log\Format;
use Qubus\Log\JsonFormat;
use Qubus\Log\Level;
use Qubus\Log\Logger;
use Qubus\Log\LogFilename;
use Qubus\Log\Loggers\DatabaseLogger;
use Qubus\Log\Loggers\FileLogger;
use Qubus\Log\Loggers\StreamLogger;
use RuntimeException;
use Stringable;

final class BackendTest extends FileLoggerTestCase
{
    public static function invalidLevels(): iterable
    {
        foreach (['bogus', 'INFO', '', 0, null, [], new \stdClass()] as $level) {
            yield [$level];
        }
    }

    #[DataProvider('invalidLevels')]
    public function testInvalidLevelsThrowPsrExceptionEvenWhenDisabled(mixed $level): void
    {
        $logger = new FileLogger($this->filesystem, params: ['enabled' => false]);
        $this->expectException(InvalidLevel::class);
        $logger->log($level, 'ignored');
    }

    public function testInvalidThresholdIsRejectedAtConstruction(): void
    {
        $this->expectException(InvalidLevel::class);
        new FileLogger($this->filesystem, 'bogus');
    }

    public function testEveryLevelAndThresholdCombination(): void
    {
        $logger = new FileLogger($this->filesystem);
        foreach (Level::PRIORITIES as $threshold => $minimum) {
            $logger->setThreshold($threshold);
            foreach (Level::PRIORITIES as $level => $priority) {
                self::assertSame($priority >= $minimum, $logger->isAvailable($level));
            }
        }
        $logger->enabled = false;
        $logger->emergency('disabled');
        self::assertFalse($this->filesystem->fileExists('emergency-' . date('Y-m-d') . '.log'));
    }

    public function testConstructorCustomFormatAndFilenameArePreserved(): void
    {
        $format = new class implements Format {
            public function create(string $level, string|Stringable $message, array $context = []): string
            {
                return 'custom';
            }
        };
        $filename = new class implements Filename {
            public function create(string $level, string $filenameFormat, string $filenameExtension): string
            {
                return 'custom.log';
            }
        };
        $logger = new FileLogger($this->filesystem, params: ['logFormat' => $format, 'logFilename' => $filename]);
        $logger->info('first');
        $logger->info('second');
        self::assertSame("custom\ncustom\n", $this->filesystem->read('custom.log'));
    }

    public function testMagicAccessCallsGetterAndSetter(): void
    {
        $logger = new FileLogger($this->filesystem);
        $logger->threshold = 'warning';
        self::assertSame('warning', $logger->threshold);
        self::assertTrue(isset($logger->threshold));
        self::assertFalse(isset($logger->missing));
        $this->expectException(\LogicException::class);
        $logger->missing = 'value';
    }

    public function testUnknownOptionsFailClearly(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new FileLogger($this->filesystem, params: ['typo' => true]);
    }

    public static function unsafeFilenames(): iterable
    {
        yield ['Y/m/d', 'log'];
        yield ['Y-m-d', '../log'];
        yield ['Y-m-d', "log\0"];
        yield ["Y\nm", 'log'];
        yield ['', 'log'];
    }

    #[DataProvider('unsafeFilenames')]
    public function testFilenameCannotEscapeItsDirectory(string $format, string $extension): void
    {
        $this->expectException(InvalidArgumentException::class);
        new LogFilename()->create('info', $format, $extension);
    }

    public function testCompositeAcceptsThirdPartyLoggersAndReusableGenerators(): void
    {
        $spy = new class extends AbstractLogger {
            public array $records = [];
            public function log($level, string|Stringable $message, array $context = []): void
            {
                $this->records[] = [$level, $message, $context];
            }
        };
        $disabled = new FileLogger($this->filesystem, params: ['enabled' => false]);
        $generator = (static function () use ($spy, $disabled) {
            yield $spy;
            yield $disabled;
        })();
        $logger = new Logger($generator);
        $logger->info('one', ['key' => 'value']);
        $logger->error('two');
        self::assertSame([['info', 'one', ['key' => 'value']], ['error', 'two', []]], $spy->records);
        self::assertFalse($this->filesystem->fileExists('info-' . date('Y-m-d') . '.log'));
    }

    public function testCompositeRejectsNonLoggers(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new Logger([new \stdClass()]);
    }

    public function testEmptyCompositeStillValidatesLevels(): void
    {
        $this->expectException(InvalidLevel::class);
        new Logger()->log('invalid', 'message');
    }

    public function testDatabaseBindsValuesAndAppliesFilteringAndRedaction(): void
    {
        $db = new PDO('sqlite::memory:');
        $db->exec('CREATE TABLE logs (date TEXT, level TEXT, message TEXT, context TEXT)');
        $logger = new DatabaseLogger(['db' => $db, 'table' => 'logs', 'threshold' => 'warning']);
        $logger->info('ignore');
        $logger->error(
            "quote'); DROP TABLE logs; -- {password}",
            ['password' => 'hidden', 'exception' => new RuntimeException('oops')]
        );
        $logger->enabled = false;
        $logger->emergency('ignore');
        $rows = $db->query('SELECT * FROM logs')->fetchAll(PDO::FETCH_ASSOC);
        self::assertCount(1, $rows);
        self::assertSame("quote'); DROP TABLE logs; -- [REDACTED]", $rows[0]['message']);
        self::assertSame('error', $rows[0]['level']);
        self::assertSame('oops', json_decode($rows[0]['context'], true)['exception']['message']);
        self::assertSame($db, $logger->db);
    }

    public function testDatabaseRejectsSqlInTableName(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new DatabaseLogger(['table' => 'logs; DROP TABLE logs; --']);
    }

    public function testDatabaseReportsSilentPdoFailure(): void
    {
        $db = new PDO('sqlite::memory:', options: [PDO::ATTR_ERRMODE => PDO::ERRMODE_SILENT]);
        $logger = new DatabaseLogger(['db' => $db, 'table' => 'missing']);
        $this->expectException(RuntimeException::class);
        $logger->error('failure');
    }

    public function testDatabaseReportsMissingConfiguration(): void
    {
        $this->expectException(RuntimeException::class);
        new DatabaseLogger()->info('failure');
    }

    public function testStreamAppendsAndCanReopenAfterRotation(): void
    {
        $path = $this->directory . '/stream.log';
        $logger = new StreamLogger($path, 'info', ['logFormat' => new JsonFormat()]);
        $logger->debug('ignored');
        self::assertFileDoesNotExist($path);
        $logger->info('one');
        $logger->info('two');
        $logger->close();
        rename($path, $path . '.old');
        $logger->error('three');
        $logger->close();
        $lines = file($path . '.old', FILE_IGNORE_NEW_LINES);
        self::assertCount(2, $lines);
        self::assertSame('two', json_decode($lines[1], true)['message']);
        self::assertSame('three', json_decode(trim(file_get_contents($path)), true)['message']);
    }

    public function testStreamDoesNotCloseCallerResource(): void
    {
        $stream = tmpfile();
        try {
            $logger = new StreamLogger($stream);
            $logger->info('one');
            $logger->close();
            unset($logger);
            self::assertIsResource($stream);
            rewind($stream);
            self::assertStringContainsString('one', stream_get_contents($stream));
        } finally {
            fclose($stream);
        }
    }

    public function testStreamRejectsRemoteWrappers(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new StreamLogger('https://example.com/log');
    }

    public function testStreamWriteFailureIsReported(): void
    {
        $logger = new StreamLogger($this->directory . '/missing/log');
        $this->expectException(RuntimeException::class);
        $logger->error('failure');
    }

    public function testConcurrentStreamWritersPreserveEveryRecord(): void
    {
        $path = $this->directory . '/concurrent.log';
        $workers = [];
        try {
            for ($worker = 0; $worker < 4; ++$worker) {
                $process = proc_open(
                    [PHP_BINARY, __DIR__ . '/Fixtures/stream-writer.php', $path, (string) $worker],
                    [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
                    $pipes
                );
                self::assertIsResource($process);
                fclose($pipes[0]);
                $workers[] = [$process, $pipes[1], $pipes[2]];
            }
            foreach ($workers as [$process, $stdout, $stderr]) {
                $output = stream_get_contents($stdout) . stream_get_contents($stderr);
                fclose($stdout);
                fclose($stderr);
                self::assertSame(0, proc_close($process), $output);
            }
            $lines = file($path, FILE_IGNORE_NEW_LINES);
            self::assertCount(120, $lines);
            $messages = [];
            foreach ($lines as $line) {
                $record = json_decode($line, true, flags: JSON_THROW_ON_ERROR);
                self::assertSame(str_repeat('x', 8192), $record['context']['payload']);
                $messages[] = $record['message'];
            }
            self::assertCount(120, array_unique($messages));
        } finally {
            foreach ($workers as [$process, $stdout, $stderr]) {
                foreach ([$stdout, $stderr] as $pipe) {
                    if (is_resource($pipe)) {
                        fclose($pipe);
                    }
                }
                if (is_resource($process)) {
                    proc_terminate($process);
                    proc_close($process);
                }
            }
        }
    }

    public function testCallerStreamIsAppendedAfterRewind(): void
    {
        $stream = fopen('php://memory', 'w+');
        try {
            fwrite($stream, "existing\n");
            rewind($stream);
            $logger = new StreamLogger($stream);
            $logger->info('new');
            rewind($stream);
            self::assertStringStartsWith("existing\n", stream_get_contents($stream));
        } finally {
            fclose($stream);
        }
    }
}
