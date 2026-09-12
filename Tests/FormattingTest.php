<?php

declare(strict_types=1);

namespace Qubus\Tests\Log;

use DateTimeImmutable;
use DateTimeZone;
use JsonSerializable;
use PHPUnit\Framework\TestCase;
use Qubus\Log\Context;
use Qubus\Log\JsonFormat;
use Qubus\Log\LogFormat;
use RuntimeException;
use Stringable;

final class FormattingTest extends TestCase
{
    public function testInterpolationDoesNotRewriteSerializedContext(): void
    {
        $record = new JsonFormat()->create('info', 'Hello {name}', ['name' => 'Jane', 'literal' => '{name}']);
        $data = json_decode($record, true, flags: JSON_THROW_ON_ERROR);
        self::assertSame('Hello Jane', $data['message']);
        self::assertSame('{name}', $data['context']['literal']);
    }

    public function testTextFormatEscapesForgedRecordsAndTerminalControls(): void
    {
        $record = new LogFormat()->create(
            'info',
            "hello\r\n[ERROR] forged\0\e[31m\u{2028}{value}",
            ['value' => "\nline"]
        );
        self::assertStringNotContainsString("\n", $record);
        self::assertStringNotContainsString("\r", $record);
        self::assertStringNotContainsString("\e", $record);
        self::assertStringContainsString('\\r\\n[ERROR]', $record);
        self::assertStringContainsString('\\x00\\x1b', $record);
        self::assertStringContainsString('\\u2028\\nline', $record);
    }

    public function testSensitiveKeysAreRedactedBeforeInterpolationAndRecursively(): void
    {
        $data = json_decode(new JsonFormat()->create('error', 'Password {password}', [
            'password' => 'do-not-log',
            'nested' => ['API-Key' => 'also-secret'],
            'object' => (object) ['Authorization' => 'Bearer secret'],
        ]), true, flags: JSON_THROW_ON_ERROR);
        self::assertSame('Password [REDACTED]', $data['message']);
        self::assertSame('[REDACTED]', $data['context']['nested']['API-Key']);
        self::assertSame('[REDACTED]', $data['context']['object']['properties']['Authorization']);
    }

    public function testRedactionCanBeConfigured(): void
    {
        $data = json_decode(new JsonFormat(sensitiveKeys: ['email'])->create('info', '{email} {token}', [
            'email' => 'private@example.com', 'token' => 'visible',
        ]), true, flags: JSON_THROW_ON_ERROR);
        self::assertSame('[REDACTED] visible', $data['message']);
    }

    public function testArbitraryContextIsSafeAndBounded(): void
    {
        $badString = new class implements Stringable {
            public function __toString(): string
            {
                throw new RuntimeException('cannot stringify');
            }
        };
        $badJson = new class implements JsonSerializable {
            public function jsonSerialize(): mixed
            {
                throw new RuntimeException('must not call');
            }
        };
        $cycle = [];
        $cycle['self'] = &$cycle;
        $resource = fopen('php://memory', 'w+');
        try {
            $record = new JsonFormat()->create('info', '{bad}', [
                'bad' => $badString, 'json' => $badJson, 'cycle' => $cycle, 'resource' => $resource,
                'binary' => "\xFF", 'infinity' => INF, 'nan' => NAN,
                'date' => new DateTimeImmutable('2026-01-01T00:00:00Z'),
                'large' => range(1, 2000),
            ]);
            $data = json_decode($record, true, flags: JSON_THROW_ON_ERROR);
            self::assertStringContainsString('[unprintable', $data['message']);
            self::assertSame('[resource]', $data['context']['resource']);
            self::assertSame("\u{FFFD}", $data['context']['binary']);
            self::assertSame('INF', $data['context']['infinity']);
            self::assertSame('2026-01-01T00:00:00.000+00:00', $data['context']['date']);
            self::assertStringContainsString('[truncated]', $record);
            self::assertLessThan(1000, count($data['context']['large']));
        } finally {
            fclose($resource);
        }
    }

    public function testExceptionsRetainDiagnosticsWithoutTraceArguments(): void
    {
        $previous = new RuntimeException('previous');
        $exception = new RuntimeException('failure', 42, $previous);
        $context = new Context()->normalize(['exception' => $exception]);
        self::assertSame('failure', $context['exception']['message']);
        self::assertSame(42, $context['exception']['code']);
        self::assertSame('previous', $context['exception']['previous']['message']);
        foreach ($context['exception']['trace'] as $frame) {
            self::assertArrayNotHasKey('args', $frame);
        }
    }

    public function testStringableMessageAndTimezone(): void
    {
        $message = new class implements Stringable {
            public function __toString(): string
            {
                return 'Hello {name}';
            }
        };
        $record = new JsonFormat(new DateTimeZone('UTC'))->create('info', $message, ['name' => 'world']);
        $data = json_decode($record, true);
        self::assertSame('Hello world', $data['message']);
        self::assertStringEndsWith('+00:00', $data['date']);
    }

    public function testLazyContextDoesNotInvokeAnInitializer(): void
    {
        $prototype = new class implements Stringable {
            public string $value;
            public function __toString(): string
            {
                return $this->value;
            }
        };
        $reflection = new \ReflectionClass($prototype);
        $lazy = $reflection->newLazyGhost(static function (): void {
            throw new RuntimeException('Logger must not initialize application objects.');
        });
        $record = new JsonFormat()->create('info', '{lazy}', ['lazy' => $lazy]);
        self::assertTrue($reflection->isUninitializedLazyObject($lazy));
        self::assertStringContainsString('[uninitialized', json_decode($record, true)['message']);
    }

    public function testPropertyAndDebugHooksAreNotExecuted(): void
    {
        $object = new class {
            public string $computed { get => throw new RuntimeException('Do not read virtual properties.'); }
            public function __debugInfo(): array
            {
                throw new RuntimeException('Do not run debug hooks.');
            }
        };
        $context = new Context()->normalize(['object' => $object]);
        self::assertSame([], $context['object']['properties']);
    }

    public function testFailingDateSubclassCannotBreakLogging(): void
    {
        $date = new class extends DateTimeImmutable {
            public function format(string $format): string
            {
                throw new RuntimeException('bad date');
            }
        };
        $context = new Context()->normalize(['date' => $date]);
        self::assertStringContainsString('[unprintable', $context['date']);
    }

    public function testDeepWideContextStillRespectsTheValueBudget(): void
    {
        $context = range(1, 5000);
        for ($i = 0; $i < 7; ++$i) {
            $context = ['nested' => $context];
        }
        $normalized = new Context()->normalize($context);
        for ($i = 0; $i < 7; ++$i) {
            $normalized = $normalized['nested'];
        }
        self::assertLessThanOrEqual(1000, count($normalized));
        self::assertSame('[truncated]', $normalized['...']);
    }
}
