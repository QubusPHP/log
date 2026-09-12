<?php

declare(strict_types=1);

namespace Qubus\Log;

use DateMalformedStringException;
use DateTimeImmutable;
use DateTimeZone;
use Stringable;

class LogFormat implements Format
{
    protected readonly Context $normalizer;

    public function __construct(
        protected readonly string $dateFormat = 'Y-m-d H:i:s.u',
        protected readonly ?DateTimeZone $timezone = null,
        array $sensitiveKeys = Context::SENSITIVE_KEYS
    ) {
        $this->normalizer = new Context($sensitiveKeys);
    }

    /**
     * @throws DateMalformedStringException
     */
    public function create(string $level, string|Stringable $message, array $context = []): string
    {
        $level = Level::validate($level);
        $context = $this->normalizer->normalize($context);
        $text = '[' . new DateTimeImmutable('now', $this->timezone)->format($this->dateFormat) . '] '
        . '[' . strtoupper($level) . '] ' . Context::interpolate($message, $context);

        return Context::singleLine($text . ($context === [] ? '' : ' ' . Context::json($context)));
    }
}
