<?php

declare(strict_types=1);

namespace Qubus\Tests\Log;

use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Qubus\Config\ConfigContainer;
use Qubus\Log\Format;
use Qubus\Log\Loggers\MailerLogger;
use Qubus\Log\Loggers\PHPMailerLogger;
use Qubus\Log\Loggers\PhpMailLogger;
use Qubus\Mail\Mailer;
use Qubus\Mail\QubusMailer;
use RuntimeException;
use Stringable;
use Symfony\Component\Mailer\Envelope;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Email;
use Symfony\Component\Mime\RawMessage;

final class MailerLoggerTest extends TestCase
{
    private function mailer(MailerInterface $transport): QubusMailer
    {
        $config = $this->createStub(ConfigContainer::class);
        $config->method('boolean')->willReturn(false);

        return new QubusMailer($config, $transport);
    }

    private function options(): array
    {
        return [
            'from' => 'logs@example.com',
            'to' => ['admin@example.com', 'ops@example.com' => 'Ops'],
            'subject' => 'Alert',
        ];
    }

    public function testRealQubusMailerBuildsIsolatedPlaintextSymfonyMessages(): void
    {
        $messages = [];
        $transport = $this->createMock(MailerInterface::class);
        $transport->expects(self::exactly(2))->method('send')->willReturnCallback(
            static function (RawMessage $message, ?Envelope $envelope = null) use (&$messages): void {
                self::assertInstanceOf(Email::class, $message);
                $messages[] = $message;
            }
        );
        $mailer = $this->mailer($transport)
            ->withDsn('null://null')
            ->withContentType('text/html')
            ->withBody('<h1>old</h1>');
        $logger = new MailerLogger($mailer, 'warning', $this->options() + ['encoding' => 'iso-8859-1']);
        $logger->info('ignored');
        $logger->error('<img src="https://example.com/track"> {password}', ['password' => 'hidden']);
        $logger->critical('second');
        $logger->enabled = false;
        $logger->emergency('ignored');
        self::assertSame('Alert', $messages[0]->getSubject());
        self::assertSame('logs@example.com', $messages[0]->getFrom()[0]->getAddress());
        self::assertCount(2, $messages[0]->getTo());
        self::assertSame('Ops', $messages[0]->getTo()[1]->getName());
        self::assertNull($messages[0]->getHtmlBody());
        self::assertSame('iso-8859-1', $messages[0]->getTextCharset());
        self::assertStringContainsString('<img', $messages[0]->getTextBody());
        self::assertStringNotContainsString('hidden', $messages[0]->getTextBody());
        self::assertStringNotContainsString('old', $messages[0]->getTextBody());
        self::assertStringNotContainsString('<img', $messages[1]->getTextBody());
        self::assertSame([], $mailer->getMessage()->getTo());
        self::assertSame('<h1>old</h1>', $mailer->getMessage()->getHtmlBody());
    }

    public function testTransportFailurePropagatesOnceWithoutRecursion(): void
    {
        $failure = new TransportException('delivery failed');
        $transport = $this->createMock(MailerInterface::class);
        $transport->expects(self::once())->method('send')->willThrowException($failure);
        $logger = new MailerLogger($this->mailer($transport), params: $this->options());
        $this->expectExceptionObject($failure);
        $logger->error('failure');
    }

    public function testCustomFormatterIsUsedAndLegacyNameUsesNewMailer(): void
    {
        $format = new class implements Format {
            public function create(string $level, string|Stringable $message, array $context = []): string
            {
                return 'custom';
            }
        };
        $transport = $this->createMock(MailerInterface::class);
        $transport->expects(self::once())->method('send')->with(self::callback(
            static fn(Email $message): bool => $message->getTextBody() === 'custom'
        ));
        $logger = new PHPMailerLogger(
            $this->mailer($transport),
            params: $this->options() + ['logFormat' => $format]
        );
        $logger->error('failure');
    }

    public function testInjectedTransportIsNotOverriddenAndFalseSendIsReported(): void
    {
        $mailer = $this->createMock(Mailer::class);
        $compositionMethods = [
            'withFrom', 'withTo', 'withSubject', 'withCharset', 'withContentType', 'withHtml', 'withBody',
        ];
        foreach ($compositionMethods as $method) {
            $mailer->expects(self::once())->method($method)->willReturnSelf();
        }
        foreach (['withSmtp', 'withMail', 'withTransport', 'withDsn'] as $method) {
            $mailer->expects(self::never())->method($method);
        }
        $mailer->expects(self::once())->method('send')->willReturn(false);
        $logger = new MailerLogger($mailer, params: $this->options());
        $this->expectException(RuntimeException::class);
        $logger->error('failure');
    }

    public function testNativeLoggerSelectsSymfonyNativeTransport(): void
    {
        $mailer = $this->createMock(Mailer::class);
        $native = $this->createStub(Mailer::class);
        $mailer->expects(self::once())->method('withMail')->willReturn($native);
        $logger = new PhpMailLogger($mailer, params: $this->options());
        self::assertSame($native, $logger->mailer);
    }

    public static function unsafeHeaders(): iterable
    {
        yield ['subject', "alert\r\nBcc: other@example.com"];
        yield ['subject', "alert\0"];
        yield ['from', "logs@example.com\nBcc: other@example.com"];
        yield ['to', ["admin@example.com\r\nBcc: other@example.com"]];
        yield ['to', ['admin@example.com' => "Admin\nBcc: other@example.com"]];
        yield ['to', ["admin@example.com\n" => 'Admin']];
        yield ['encoding', "utf-8\r\nX-Header: bad"];
        yield ['encoding', 'utf-8; other=bad'];
    }

    #[DataProvider('unsafeHeaders')]
    public function testHeaderInjectionIsRejected(string $option, mixed $value): void
    {
        $logger = new MailerLogger($this->createStub(Mailer::class));
        $this->expectException(InvalidArgumentException::class);
        $logger->{$option} = $value;
    }

    public function testMissingAddressesFailBeforeDelivery(): void
    {
        $mailer = $this->createMock(Mailer::class);
        $mailer->expects(self::never())->method('send');
        $logger = new MailerLogger($mailer);
        $this->expectException(RuntimeException::class);
        $logger->error('failure');
    }

    public function testNativeShellParametersAreNoLongerAccepted(): void
    {
        $mailer = $this->createStub(Mailer::class);
        $mailer->method('withMail')->willReturnSelf();
        $this->expectException(InvalidArgumentException::class);
        new PhpMailLogger($mailer, params: ['parameter' => '-X/tmp/mail.log']);
    }
}
