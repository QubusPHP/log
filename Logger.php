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

namespace Qubus\Log;

use InvalidArgumentException;
use Psr\Log\AbstractLogger;
use Psr\Log\LoggerInterface;
use Qubus\Log\Loggers\BaseLogger;
use Stringable;

/** Fan out to PSR-3 loggers in order. Delivery stops if a logger throws. */
class Logger extends AbstractLogger
{
    /** @var list<LoggerInterface> */
    protected array $loggers = [];

    public function __construct(iterable $loggers = [])
    {
        // Materialize once so generators can be used for more than one record.
        foreach ($loggers as $logger) {
            if (!$logger instanceof LoggerInterface) {
                throw new InvalidArgumentException('Every logger must implement Psr\\Log\\LoggerInterface.');
            }
            $this->loggers[] = $logger;
        }
    }

    public function log($level, string|Stringable $message, array $context = []): void
    {
        $level = Level::validate($level);
        foreach ($this->loggers as $logger) {
            if ($logger instanceof BaseLogger && !$logger->isAvailable($level)) {
                continue;
            }
            $logger->log($level, $message, $context);
        }
    }
}
