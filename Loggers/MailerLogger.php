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
use Qubus\Mail\Mailer;
use RuntimeException;
use Stringable;
use Symfony\Component\Mime\Address;

/** Sends plain-text records through the injected Qubus/Symfony mail transport. */
class MailerLogger extends BaseLogger
{
    protected string $subject = 'Log notification';
    protected array $to = [];
    protected string $from = '';
    protected string $encoding = 'utf-8';
    protected Format $logFormat;

    public function __construct(
        public readonly Mailer $mailer,
        string $threshold = LogLevel::ERROR,
        array $params = []
    ) {
        $this->logFormat = new LogFormat();
        $this->setThreshold($threshold);
        parent::__construct($params);
    }

    public function log($level, string|Stringable $message, array $context = []): void
    {
        if (!$this->isAvailable($level)) {
            return;
        }
        $this->send($this->logFormat->create($level, $message, $context));
    }

    protected function send(string $content): void
    {
        if ($this->from === '' || $this->to === []) {
            throw new RuntimeException('Mail logging requires a sender and at least one recipient.');
        }
        // Fluent calls return new instances. Keep the injected transport configuration.
        // Set charset and plaintext mode before the body to avoid stale HTML/charset state.
        $sent = $this->mailer
            ->withFrom($this->from)
            ->withTo($this->to)
            ->withSubject($this->subject)
            ->withCharset($this->encoding)
            ->withContentType('text/plain')
            ->withHtml(false)
            ->withBody($content)
            ->send();
        if (!$sent) {
            throw new RuntimeException('The mail transport did not accept the log record.');
        }
        // Transport exceptions propagate to the caller; never log failures through this mailer.
    }

    public function setSubject(string $subject): void
    {
        self::validateHeader($subject);
        $this->subject = $subject;
    }

    public function getSubject(): string
    {
        return $this->subject;
    }

    public function setEncoding(string $encoding): void
    {
        if (!preg_match('/\A[A-Za-z0-9][A-Za-z0-9._-]*\z/D', $encoding)) {
            throw new InvalidArgumentException('Invalid mail charset.');
        }
        $this->encoding = $encoding;
    }

    public function getEncoding(): string
    {
        return $this->encoding;
    }

    public function setFrom(string $value): void
    {
        self::validateHeader($value);
        new Address($value);
        $this->from = $value;
    }

    public function getFrom(): string
    {
        return $this->from;
    }

    /** Accepts addresses or address => display name pairs; validates every array value. */
    public function setTo(string|array $value): void
    {
        $recipients = (array) $value;
        foreach ($recipients as $key => $recipient) {
            if (!is_string($recipient)) {
                throw new InvalidArgumentException('Mail recipients must be strings.');
            }
            self::validateHeader($recipient);
            if (is_string($key)) {
                self::validateHeader($key);
                new Address($key, $recipient);
            } else {
                new Address($recipient);
            }
        }
        $this->to = $recipients;
    }

    public function getTo(): array
    {
        return $this->to;
    }

    public function setLogFormat(Format $logFormat): void
    {
        $this->logFormat = $logFormat;
    }

    private static function validateHeader(string $value): void
    {
        if (preg_match('/[\x00-\x1f\x7f]/', $value)) {
            throw new InvalidArgumentException('Mail headers cannot contain control characters.');
        }
    }
}
