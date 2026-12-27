<?php

declare(strict_types=1);

namespace Tests\Unit\Runtime\Process;

use PHPUnit\Framework\TestCase;
use Rombt\ThemeCore\Runtime\Process\ExternalProcessRunner;
use RuntimeException;

final class ExternalProcessRunnerTest extends TestCase
{
    public function testAcceptsExitCodeZeroByDefault(): void
    {
        $this->expectNotToPerformAssertions();

        (new ExternalProcessRunner())->run([
            PHP_BINARY,
            '-r',
            'exit(0);',
        ]);
    }

    public function testAcceptsExitCodeOneWhenExplicitlyAllowed(): void
    {
        $this->expectNotToPerformAssertions();

        (new ExternalProcessRunner())->run(
            [
                PHP_BINARY,
                '-r',
                'exit(1);',
            ],
            [0, 1],
        );
    }

    public function testRejectsExitCodeOneWhenItIsNotAllowed(): void
    {
        try {
            (new ExternalProcessRunner())->run([
                PHP_BINARY,
                '-r',
                'exit(1);',
            ]);

            self::fail('Expected the process runner to reject exit code 1.');
        } catch (RuntimeException $exception) {
            self::assertStringContainsString('exit code 1', $exception->getMessage());
        }
    }

    public function testRejectsExitCodeTwoWhenOnlyZeroAndOneAreAllowed(): void
    {
        try {
            (new ExternalProcessRunner())->run(
                [
                    PHP_BINARY,
                    '-r',
                    'exit(2);',
                ],
                [0, 1],
            );

            self::fail('Expected the process runner to reject exit code 2.');
        } catch (RuntimeException $exception) {
            self::assertStringContainsString('exit code 2', $exception->getMessage());
        }
    }

    public function testIncludesStandardOutputAndErrorOutputInFailure(): void
    {
        try {
            (new ExternalProcessRunner())->run(
                [
                    PHP_BINARY,
                    '-r',
                    'fwrite(STDOUT, "stdout marker"); fwrite(STDERR, "stderr marker"); exit(3);',
                ],
                [0, 1],
            );

            self::fail('Expected the process runner to reject exit code 3.');
        } catch (RuntimeException $exception) {
            self::assertStringContainsString('exit code 3', $exception->getMessage());
            self::assertStringContainsString('stdout marker', $exception->getMessage());
            self::assertStringContainsString('stderr marker', $exception->getMessage());
        }
    }
}
