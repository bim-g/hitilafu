<?php

namespace Wepesi\Hitilafu\Tests;

use PHPUnit\Framework\TestCase;

/**
 * End-to-end tests: every fixture runs in a separate PHP process because the
 * handler terminates the script. Assertions avoid depending on the output
 * format (HTML page, CLI text or JSON) where possible.
 */
final class HandlerTest extends TestCase
{
    /**
     * @return array{0: int, 1: string}
     */
    private function runFixture(string $name): array
    {
        $command = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/fixtures/' . $name . '.php') . ' 2>&1';
        exec($command, $lines, $exitCode);

        return [$exitCode, implode("\n", $lines)];
    }

    public function testScriptWithoutErrorsIsUntouched(): void
    {
        [$exitCode, $output] = $this->runFixture('no_error');

        self::assertSame(0, $exitCode);
        self::assertSame('all good', $output);
    }

    public function testUncaughtExceptionIsReported(): void
    {
        [$exitCode, $output] = $this->runFixture('uncaught_exception');

        self::assertSame(1, $exitCode);
        self::assertStringContainsString('RuntimeException', $output);
        self::assertStringContainsString('Something exploded in the fixture', $output);
        self::assertStringContainsString('failingFunction', $output);
        self::assertStringContainsString('uncaught_exception.php', $output);
    }

    public function testWarningIsConvertedToErrorException(): void
    {
        [$exitCode, $output] = $this->runFixture('warning');

        self::assertSame(1, $exitCode);
        self::assertStringContainsString('ErrorException', $output);
        self::assertStringContainsString('Undefined array key', $output);
    }

    public function testCustomSolutionIsShown(): void
    {
        [, $output] = $this->runFixture('custom_solution');

        self::assertStringContainsString('Check the payment gateway', $output);
    }

    public function testBuiltInSolutionIsShown(): void
    {
        [, $output] = $this->runFixture('builtin_solution');

        self::assertStringContainsString('Database Connection Failed', $output);
    }

    public function testHtmlInMessageIsEscapedOnTheErrorPage(): void
    {
        [, $output] = $this->runFixture('html_in_message');

        if (stripos($output, '<html') === false) {
            self::markTestSkipped('Not rendered as HTML in this environment.');
        }

        self::assertStringNotContainsString('<script>alert("xss")</script>', $output);
        self::assertStringContainsString('&lt;script&gt;', $output);
    }
}
