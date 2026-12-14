<?php

declare(strict_types=1);

namespace CN\PCSS\Tests;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Every example runs on its own, as a reader would run it, without warnings. */
final class ExamplesTest extends TestCase
{
    private const DIRECTORY = __DIR__ . '/../src/Examples/Css';

    /** @return iterable<string, array{string}> */
    public static function exampleProvider(): iterable
    {
        foreach (glob(self::DIRECTORY . '/[0-9]*.php') ?: [] as $file) {
            yield basename($file) => [$file];
        }
    }

    public function testThereAreTenExamples(): void
    {
        $this->assertCount(10, iterator_to_array(self::exampleProvider()));
    }

    #[DataProvider('exampleProvider')]
    public function testExampleRuns(string $file): void
    {
        $process = proc_open(
            [PHP_BINARY, '-d', 'display_errors=stderr', '-d', 'error_reporting=-1', '-d', 'xdebug.mode=off', $file],
            [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes,
        );
        $this->assertIsResource($process);

        $output = (string) stream_get_contents($pipes[1]);
        $errors = (string) stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);

        $this->assertSame(0, proc_close($process), $errors);
        $this->assertSame('', $errors);
        $this->assertNotSame('', trim($output));
    }
}
