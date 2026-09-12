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

use function date;

class LogFilename implements Filename
{
    /**
     * Create the log filename.
     *
     * @param string $level The log level.
     * @param string $filenameFormat    Accepts the same parameters as PHP's date function.
     * @param string $filenameExtension Accepts a file extension such as log.
     * @return string The filename for the log file that will be written
     */
    public function create(string $level, string $filenameFormat, string $filenameExtension): string
    {
        $level = Level::validate($level);
        $date = date($filenameFormat);
        if (
            $date === '' || strpbrk($date, '/\\') !== false || preg_match('/[\x00-\x1f\x7f]/', $date)
            || !preg_match('/\A[A-Za-z0-9]+\z/D', $filenameExtension)
        ) {
            throw new InvalidArgumentException(
                'The filename date must be a single safe component and the extension alphanumeric.'
            );
        }

        return $level . '-' . $date . '.' . $filenameExtension;
    }
}
