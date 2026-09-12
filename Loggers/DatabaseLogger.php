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
use PDO;
use Qubus\Log\Context;
use RuntimeException;
use Stringable;

class DatabaseLogger extends BaseLogger
{
    protected ?string $table = null;
    protected ?PDO $db = null;

    public function setDb(PDO $value): void
    {
        $this->db = $value;
    }

    public function getDb(): PDO
    {
        return $this->db ?? throw new RuntimeException('A PDO connection is required.');
    }

    public function setTable(string $table): void
    {
        if (!preg_match('/\A[A-Za-z_][A-Za-z0-9_]*\z/D', $table)) {
            throw new InvalidArgumentException('The log table must be a simple SQL identifier.');
        }
        $this->table = $table;
    }

    public function getTable(): ?string
    {
        return $this->table;
    }

    public function log($level, string|Stringable $message, array $context = []): void
    {
        if (!$this->isAvailable($level)) {
            return;
        }
        $context = new Context()->normalize($context);
        $this->execute([
            'date' => $this->getDate(),
            'level' => $level,
            'message' => Context::interpolate($message, $context),
            'context' => Context::json($context),
        ]);
    }

    protected function execute(array $data): void
    {
        if ($this->table === null) {
            throw new RuntimeException('A log table is required.');
        }
        // Revalidate even when a subclass has changed the protected property.
        $this->setTable($this->table);
        $db = $this->getDb();
        $driver = $db->getAttribute(PDO::ATTR_DRIVER_NAME);
        $quote = $driver === 'mysql' ? '`' : '"';
        $table = $quote . $this->table . $quote;
        $statement = $db->prepare('INSERT INTO ' . $table
            . ' (date, level, message, context) VALUES (:date, :level, :message, :context)');
        if ($statement === false || !$statement->execute($data)) {
            throw new RuntimeException('Unable to insert the log record.');
        }
    }
}
