<?php

namespace Wepesi\Hitilafu\Tests;

use PHPUnit\Framework\TestCase;

/**
 * Behaviour on the command line. Each fixture runs in its own PHP process
 * because the handler ends the script with exit().
 */
final class CliFeaturesTest extends TestCase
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

    public function testPhpErrorIsRenderedInsteadOfCrashingTheHandler(): void
    {
        [$exitCode, $output] = $this->runFixture('php_error');

        self::assertSame(1, $exitCode);
        self::assertStringContainsString('Call to undefined function undefined_function_for_test()', $output);
        self::assertStringNotContainsString('must be of type Exception', $output);
    }

    public function testTypeErrorIsRendered(): void
    {
        [$exitCode, $output] = $this->runFixture('type_error');

        self::assertSame(1, $exitCode);
        self::assertStringContainsString('TypeError', $output);
        self::assertStringContainsString('needsString', $output);
    }

    public function testErrorSuppressedWithAtOperatorIsIgnored(): void
    {
        [$exitCode, $output] = $this->runFixture('suppressed_error');

        self::assertSame(0, $exitCode);
        self::assertSame('survived', $output);
    }

    public function testErrorOutsideErrorReportingLevelIsIgnored(): void
    {
        [$exitCode, $output] = $this->runFixture('masked_error');

        self::assertSame(0, $exitCode);
        self::assertSame('survived', $output);
    }

    public function testErrorsCanBeCaughtAsErrorException(): void
    {
        [$exitCode, $output] = $this->runFixture('caught_error');

        self::assertSame(0, $exitCode);
        self::assertSame('caught: ErrorException', $output);
    }

    public function testCustomSolutionPatterns(): void
    {
        [, $output] = $this->runFixture('solution_patterns');

        self::assertStringContainsString('Solution: SOLUTION_SLASH', $output);
        self::assertStringContainsString('Solution: SOLUTION_BACKSLASH', $output);
        self::assertStringContainsString('Solution: SOLUTION_REGEX', $output);
        self::assertStringNotContainsString('Solution: SOLUTION_NO_MATCH', $output);
        self::assertStringNotContainsString('Solution: SOLUTION_INVALID', $output);
        // The real error is shown, not a preg_match() warning.
        self::assertStringContainsString('BOOOM in app/models', $output);
        self::assertStringNotContainsString('preg_match', $output);
    }

    public function testReportersReceiveTheErrorAndFailuresDoNotBlockRendering(): void
    {
        [$exitCode, $output] = $this->runFixture('reporters');

        self::assertSame(1, $exitCode);
        self::assertStringContainsString('REPORTED: reported error', $output);
        self::assertStringContainsString('SECOND REPORTER: LogicException', $output);
        self::assertStringContainsString('Hitilafu reporter failed: reporter is broken', $output);
        self::assertSame(1, substr_count($output, 'REPORTED: reported error'), 'Each reporter runs once.');
        self::assertStringContainsString('Stack trace:', $output);
    }

    public function testUnregisterRestoresThePreviousHandler(): void
    {
        [, $output] = $this->runFixture('unregister');

        self::assertStringContainsString('registered=true', $output);
        self::assertStringContainsString('registered=false', $output);
        self::assertStringContainsString('PREVIOUS HANDLER: after unregister', $output);
        self::assertStringNotContainsString('Stack trace:', $output);
    }

    public function testMemoryExhaustionIsRendered(): void
    {
        [, $probe] = $this->runFixture('oom_shutdown_probe');
        if (strpos($probe, 'SHUTDOWN_RAN') === false) {
            self::markTestSkipped(
                'This PHP build (' . PHP_VERSION . ') does not run shutdown functions after memory exhaustion, '
                . 'so no handler can render the error here.'
            );
        }

        [$exitCode, $output] = $this->runFixture('memory_exhaustion');

        $details = 'exit code ' . $exitCode . ', PHP ' . PHP_VERSION . ', output: ' . $output;
        self::assertNotSame(0, $exitCode, $details);
        self::assertStringContainsString('Allowed memory size', $output, $details);
        self::assertStringContainsString('Solution: Memory Limit Exceeded', $output, $details);
    }

    public function testCliOutputIsPlainText(): void
    {
        [, $output] = $this->runFixture('uncaught_exception');

        self::assertStringNotContainsString('<html', $output);
        self::assertStringContainsString('Stack trace:', $output);
        self::assertMatchesRegularExpression('/>\s+\d+ \| .*throw new RuntimeException/', $output);
    }
}
