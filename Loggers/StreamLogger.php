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

use InvalidArgumentException;
use Psr\Log\LogLevel;
use Qubus\Log\Format;
use Qubus\Log\LogFormat;
use RuntimeException;
use Stringable;

/** Append records without reading existing logs; local files use an exclusive write lock. */
class StreamLogger extends BaseLogger
{
    /** @var resource|null */
    private $stream = null;
    private ?string $path = null;
    protected bool $useLock = true;
    protected Format $logFormat;

    /** @param resource|string $stream Writable stream, local path, php://stdout, or php://stderr. */
    public function __construct(mixed $stream, string $threshold = LogLevel::DEBUG, array $params = [])
    {
        if (is_string($stream)) {
            if (
                $stream === '' || str_contains($stream, "\0")
                || (str_contains($stream, '://') && !in_array($stream, ['php://stdout', 'php://stderr'], true))
            ) {
                throw new InvalidArgumentException('Expected a local log path, php://stdout, or php://stderr.');
            }
            $this->path = $stream;
            $this->useLock = !str_starts_with($stream, 'php://');
        } elseif (is_resource($stream) && get_resource_type($stream) === 'stream') {
            $mode = stream_get_meta_data($stream)['mode'];
            if (!strpbrk($mode, 'waxc+')) {
                throw new InvalidArgumentException('The log stream must be writable.');
            }
            $this->stream = $stream;
            $this->useLock = stream_supports_lock($stream);
        } else {
            throw new InvalidArgumentException('Expected a writable stream or path.');
        }
        $this->logFormat = new LogFormat();
        $this->setThreshold($threshold);
        parent::__construct($params);
    }

    public function setUseLock(bool $useLock): void
    {
        $this->useLock = $useLock;
    }

    public function setLogFormat(Format $logFormat): void
    {
        $this->logFormat = $logFormat;
    }

    public function log($level, string|Stringable $message, array $context = []): void
    {
        if (!$this->isAvailable($level)) {
            return;
        }
        $record = $this->logFormat->create($level, $message, $context) . "\n";
        if ($this->stream === null && $this->path !== null) {
            $stream = @fopen($this->path, 'ab');
            if ($stream === false) {
                throw new RuntimeException('Unable to open the log stream.');
            }
            $this->stream = $stream;
        }
        if (!is_resource($this->stream)) {
            throw new RuntimeException('The log stream is closed.');
        }
        if ($this->useLock && !flock($this->stream, LOCK_EX)) {
            throw new RuntimeException('Unable to lock the log stream.');
        }
        try {
            if (stream_get_meta_data($this->stream)['seekable'] && fseek($this->stream, 0, SEEK_END) !== 0) {
                throw new RuntimeException('Unable to seek to the end of the log stream.');
            }
            $length = strlen($record);
            $offset = 0;
            while ($offset < $length) {
                $written = @fwrite($this->stream, substr($record, $offset));
                if ($written === false || $written === 0) {
                    throw new RuntimeException('Unable to write the log record.');
                }
                $offset += $written;
            }
            if (!fflush($this->stream)) {
                throw new RuntimeException('Unable to flush the log stream.');
            }
        } finally {
            if ($this->useLock) {
                flock($this->stream, LOCK_UN);
            }
        }
    }

    /** Close owned handles (also useful after external rotation). Caller-owned streams remain open. */
    public function close(): void
    {
        if ($this->path !== null) {
            if (is_resource($this->stream)) {
                fclose($this->stream);
            }
            $this->stream = null;
        }
    }

    public function __destruct()
    {
        $this->close();
    }
}
