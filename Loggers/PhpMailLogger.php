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

use Psr\Log\LogLevel;
use Qubus\Mail\Mailer;

/** Native delivery through Symfony Mailer; no raw mail() headers or shell parameters. */
class PhpMailLogger extends MailerLogger
{
    public function __construct(Mailer $mailer, string $threshold = LogLevel::ERROR, array $params = [])
    {
        parent::__construct($mailer->withMail(), $threshold, $params);
    }
}
