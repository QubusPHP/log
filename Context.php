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

use DateTimeInterface;
use ReflectionObject;
use Stringable;
use Throwable;

/** Bounded context normalization shared by the default formatters. */
final class Context
{
    public const array SENSITIVE_KEYS = [
        'password', 'passwd', 'secret', 'token', 'access_token', 'refresh_token',
        'api_key', 'authorization', 'cookie', 'set-cookie', 'client_secret',
    ];

    private array $sensitiveKeys;

    public function __construct(array $sensitiveKeys = self::SENSITIVE_KEYS)
    {
        $this->sensitiveKeys = array_map(self::key(...), $sensitiveKeys);
    }

    public function normalize(array $context): array
    {
        $remaining = 1000;

        return $this->value($context, 0, $remaining);
    }

    private static function key(string $key): string
    {
        return strtolower(str_replace(['_', '-'], '', $key));
    }

    private function value(mixed $value, int $depth, int &$remaining): mixed
    {
        if (--$remaining < 0 || $depth >= 8) {
            return '[truncated]';
        }
        if (is_array($value)) {
            $result = [];
            foreach ($value as $key => $item) {
                if ($remaining <= 0) {
                    $result['...'] = '[truncated]';
                    break;
                }
                if (in_array(self::key((string) $key), $this->sensitiveKeys, true)) {
                    --$remaining;
                    $result[$key] = '[REDACTED]';
                } else {
                    $result[$key] = $this->value($item, $depth + 1, $remaining);
                }
            }

            return $result;
        }
        if (is_object($value) && new ReflectionObject($value)->isUninitializedLazyObject($value)) {
            return '[uninitialized ' . $value::class . ']';
        }
        if ($value instanceof Throwable) {
            // Arguments can contain credentials. Store only frame locations and call names.
            $trace = [];
            foreach (array_slice($value->getTrace(), 0, 50) as $frame) {
                $trace[] = array_intersect_key($frame, array_flip(['file', 'line', 'class', 'type', 'function']));
            }

            return $this->value([
                'class' => $value::class,
                'message' => $value->getMessage(),
                'code' => $value->getCode(),
                'file' => $value->getFile(),
                'line' => $value->getLine(),
                'trace' => $trace,
                'previous' => $value->getPrevious(),
            ], $depth + 1, $remaining);
        }
        if ($value instanceof DateTimeInterface) {
            try {
                return @$value->format(DateTimeInterface::RFC3339_EXTENDED);
            } catch (Throwable) {
                return '[unprintable ' . $value::class . ']';
            }
        }
        if ($value instanceof Stringable) {
            try {
                return @(string) $value;
            } catch (Throwable) {
                return '[unprintable ' . $value::class . ']';
            }
        }
        if (is_object($value)) {
            // Casting reads stored values without invoking property hooks. Mangled names
            // contain NUL bytes and denote private/protected fields, which are omitted.
            $properties = [];
            foreach ((array) $value as $name => $item) {
                if (str_contains((string) $name, "\0")) {
                    continue;
                }
                if (count($properties) >= $remaining) {
                    break;
                }
                $properties[$name] = $item;
            }
            return $this->value(
                ['class' => $value::class, 'properties' => $properties],
                $depth + 1,
                $remaining
            );
        }
        if (is_resource($value) || gettype($value) === 'resource (closed)') {
            return '[resource]';
        }
        if (is_float($value) && !is_finite($value)) {
            return is_nan($value) ? 'NAN' : ($value > 0 ? 'INF' : '-INF');
        }

        return $value;
    }

    /** Interpolate only the message, never serialized context. */
    public static function interpolate(string|Stringable $message, array $context): string
    {
        $replace = [];
        foreach ($context as $key => $value) {
            if ($value === null || is_scalar($value)) {
                $replace['{' . $key . '}'] = (string) $value;
            }
        }

        return strtr((string) $message, $replace);
    }

    public static function json(array $data): string
    {
        return json_encode($data, JSON_INVALID_UTF8_SUBSTITUTE | JSON_PARTIAL_OUTPUT_ON_ERROR | JSON_UNESCAPED_SLASHES);
    }

    /** Keep text records on one line and escape terminal control sequences. */
    public static function singleLine(string $text): string
    {
        $text = str_replace(
            ["\r", "\n", "\t", "\u{2028}", "\u{2029}"],
            ['\\r', '\\n', '\\t', '\\u2028', '\\u2029'],
            $text
        );

        return preg_replace_callback(
            '/[\x00-\x1f\x7f]/',
            static fn(array $match): string => sprintf('\\x%02x', ord($match[0])),
            $text
        );
    }
}
