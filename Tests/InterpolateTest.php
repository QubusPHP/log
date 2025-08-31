<?php

declare(strict_types=1);

namespace Qubus\Tests\Log;

use League\Flysystem\FilesystemException;
use PHPUnit\Framework\Assert;
use PHPUnit\Framework\TestCase;
use Psr\Log\LogLevel;
use Qubus\Config\Collection;
use Qubus\Exception\Exception;
use Qubus\FileSystem\Adapter\LocalFlysystemAdapter;
use Qubus\FileSystem\FileSystem;
use Qubus\Log\Logger;
use Qubus\Log\Loggers\FileLogger;
use ReflectionException;
use SplObjectStorage;

use function date;
use function strpos;

class InterpolateTest extends TestCase
{
    protected LocalFlysystemAdapter $adapter;
    protected FileSystem $filesystem;

    /**
     * @throws Exception
     */
    public function setUp(): void
    {
        $config = Collection::factory([
            'path' => __DIR__ . '/config',
        ]);

        $this->adapter = new LocalFlysystemAdapter($config);
        $this->filesystem = new FileSystem($this->adapter);
    }

    /**
     * @throws ReflectionException
     * @throws FilesystemException
     */
    public function testInterpolate()
    {
        $logger = new FileLogger($this->filesystem, LogLevel::INFO);

        $values = [
            'animal' => 'cat',
        ];

        $logger->info('A horse is a {animal}.', $values);

        $logs = $this->filesystem->read('info' . '-' . date('Y-m-d') . '.log'); // read the logs into a string

        $containsCat = false;

        if (str_contains($logs, 'cat')) {
            $containsCat = true;
        }

        Assert::assertTrue($containsCat);
    }

    /**
     * @throws ReflectionException
     * @throws FilesystemException
     */
    public function testInterpolateWithSplObjectStorage()
    {
        $storage = new SplObjectStorage();

        $storage->attach(new FileLogger($this->filesystem, LogLevel::INFO));

        $logger = new Logger($storage);

        $values = [
            'animal' => 'dog',
        ];

        $logger->info('A pig is a {animal}.', $values);

        $logs = $this->filesystem->read('info' . '-' . date('Y-m-d') . '.log'); // read the logs into a string

        $containsDog = false;

        if (str_contains($logs, 'dog')) {
            $containsDog = true;
        }

        Assert::assertTrue($containsDog);
    }
}
