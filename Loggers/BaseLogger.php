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

use DateTimeImmutable;
use InvalidArgumentException;
use LogicException;
use Psr\Log\AbstractLogger;
use Psr\Log\LogLevel;
use Qubus\Log\Context;
use Qubus\Log\Level;
use ReflectionObject;
use Stringable;

abstract class BaseLogger extends AbstractLogger
{
    public bool $enabled = true;
    public string $dateFormat = 'Y-m-d H:i:s.u';
    protected string $threshold = LogLevel::DEBUG;

    public function __construct(array $params = [])
    {
        $reflection = new ReflectionObject($this);
        foreach ($params as $name => $value) {
            if (!is_string($name)) {
                throw new InvalidArgumentException('Logger option names must be strings.');
            }
            $setter = 'set' . $name;
            if ($reflection->hasMethod($setter) && $reflection->getMethod($setter)->isPublic()) {
                $this->{$setter}($value);
            } elseif (
                $reflection->hasProperty($name)
                && ($property = $reflection->getProperty($name))->isPublic()
                && !$property->isReadOnly() && !$property->isStatic()
            ) {
                $this->{$name} = $value;
            } else {
                throw new InvalidArgumentException('Unknown or unwritable logger option: ' . $name);
            }
        }
    }

    public function setThreshold(string $threshold): void
    {
        $this->threshold = Level::validate($threshold);
    }

    public function getThreshold(): string
    {
        return $this->threshold;
    }

    public function isAvailable(mixed $level): bool
    {
        $level = Level::validate($level);

        return $this->enabled && Level::PRIORITIES[$level] >= Level::PRIORITIES[$this->threshold];
    }

    protected function getDate(): string
    {
        return new DateTimeImmutable()->format($this->dateFormat);
    }

    protected function stringify(array $data = []): string
    {
        return $data === [] ? '' : Context::json(new Context()->normalize($data));
    }

    protected function interpolate(string|Stringable $message, array $context = []): string
    {
        return Context::interpolate($message, new Context()->normalize($context));
    }

    public function __get(string $name): mixed
    {
        $getter = 'get' . $name;
        if (is_callable([$this, $getter]) && new ReflectionObject($this)->getMethod($getter)->isPublic()) {
            return $this->{$getter}();
        }

        throw new LogicException('Unknown or unreadable property: ' . static::class . '::' . $name);
    }

    public function __set(string $name, mixed $value): void
    {
        $setter = 'set' . $name;
        if (is_callable([$this, $setter]) && new ReflectionObject($this)->getMethod($setter)->isPublic()) {
            $this->{$setter}($value);
            return;
        }

        throw new LogicException('Unknown or unwritable property: ' . static::class . '::' . $name);
    }

    public function __isset(string $name): bool
    {
        $getter = 'get' . $name;

        return is_callable([$this, $getter]) && new ReflectionObject($this)->getMethod($getter)->isPublic()
        && $this->{$getter}() !== null;
    }
}
