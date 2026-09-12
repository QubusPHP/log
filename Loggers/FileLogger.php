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

namespace Qubus\Log\Loggers;

use League\Flysystem\FilesystemOperator;
use Psr\Log\LogLevel;
use Qubus\Log\Filename;
use Qubus\Log\Format;
use Qubus\Log\LogFilename;
use Qubus\Log\LogFormat;
use Stringable;

/** Flysystem has no atomic append. Use StreamLogger for concurrent local writers. */
class FileLogger extends BaseLogger
{
    protected string $filenameFormat = 'Y-m-d';
    protected string $filenameExtension = 'log';
    protected Format $logFormat;
    protected Filename $logFilename;

    public function __construct(
        public readonly FilesystemOperator $filesystem,
        string $threshold = LogLevel::DEBUG,
        array $params = []
    ) {
        $this->logFormat = new LogFormat();
        $this->logFilename = new LogFilename();
        $this->setThreshold($threshold);
        parent::__construct($params);
    }

    public function log($level, string|Stringable $message, array $context = []): void
    {
        if (!$this->isAvailable($level)) {
            return;
        }
        $filename = $this->logFilename->create($level, $this->filenameFormat, $this->filenameExtension);
        $record = $this->logFormat->create($level, $message, $context);
        $contents = $this->filesystem->fileExists($filename) ? $this->filesystem->read($filename) : '';
        $this->filesystem->write($filename, $contents . $record . "\n");
    }

    public function setFilenameFormat(string $filenameFormat): void
    {
        new LogFilename()->create(LogLevel::DEBUG, $filenameFormat, $this->filenameExtension);
        $this->filenameFormat = $filenameFormat;
    }

    public function setFilenameExtension(string $filenameExtension): void
    {
        new LogFilename()->create(LogLevel::DEBUG, $this->filenameFormat, $filenameExtension);
        $this->filenameExtension = $filenameExtension;
    }

    public function setLogFormat(Format $logFormat): void
    {
        $this->logFormat = $logFormat;
    }

    public function setLogFilename(Filename $logFilename): void
    {
        $this->logFilename = $logFilename;
    }
}
