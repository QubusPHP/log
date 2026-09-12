<?php

declare(strict_types=1);

require dirname(__DIR__, 2) . '/vendor/autoload.php';

$logger = new Qubus\Log\Loggers\StreamLogger($argv[1], params: ['logFormat' => new Qubus\Log\JsonFormat()]);
for ($i = 0; $i < 30; ++$i) {
    $logger->info($argv[2] . ':' . $i, ['payload' => str_repeat('x', 8192)]);
}
$logger->close();
