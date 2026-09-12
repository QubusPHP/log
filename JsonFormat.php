<?php

declare(strict_types=1);

namespace Qubus\Log;

use DateMalformedStringException;
use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use Stringable;

/** One JSON object per record, suitable for structured log ingestion. */
final class JsonFormat extends LogFormat
{
    public function __construct(?DateTimeZone $timezone = null, array $sensitiveKeys = Context::SENSITIVE_KEYS)
    {
        parent::__construct(DateTimeInterface::RFC3339_EXTENDED, $timezone, $sensitiveKeys);
    }

    /**
     * @throws DateMalformedStringException
     */
    public function create(string $level, string|Stringable $message, array $context = []): string
    {
        $level = Level::validate($level);
        $context = $this->normalizer->normalize($context);

        return Context::json([
            'date' => new DateTimeImmutable('now', $this->timezone)->format($this->dateFormat),
            'level' => $level,
            'message' => Context::interpolate($message, $context),
            'context' => $context,
        ]);
    }
}
