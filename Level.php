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

use Psr\Log\InvalidArgumentException;
use Psr\Log\LogLevel;

/** The eight PSR-3 levels, ordered from least to most severe. */
final class Level
{
    public const array PRIORITIES = [
        LogLevel::DEBUG => 0,
        LogLevel::INFO => 1,
        LogLevel::NOTICE => 2,
        LogLevel::WARNING => 3,
        LogLevel::ERROR => 4,
        LogLevel::CRITICAL => 5,
        LogLevel::ALERT => 6,
        LogLevel::EMERGENCY => 7,
    ];

    public static function validate(mixed $level): string
    {
        if (!is_string($level) || !isset(self::PRIORITIES[$level])) {
            throw new InvalidArgumentException('Expected one of the eight PSR-3 log level strings.');
        }

        return $level;
    }
}
