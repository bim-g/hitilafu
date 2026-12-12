<?php

namespace Wepesi\Hitilafu\Tests;

use PHPUnit\Framework\TestCase;

/**
 * Behaviour in a web request: the fixtures in tests/fixtures/web are served
 * by PHP's built-in web server so headers, status codes and bodies are real.
 */
final class WebFeaturesTest extends TestCase
{
    /** @var resource|null */
    private static $server = null;
    private static string $baseUrl = '';

    public static function setUpBeforeClass(): void
    {
        $probe = stream_socket_server('tcp://127.0.0.1:0', $errno, $errstr);
        if ($probe === false) {
            self::markTestSkipped('Cannot open a local port: ' . $errstr);
        }
        $address = stream_socket_get_name($probe, false);
        fclose($probe);
        $port = (int)substr($address, strrpos($address, ':') + 1);

        $command = [PHP_BINARY, '-S', '127.0.0.1:' . $port, '-t', __DIR__ . '/fixtures/web'];
        $null = DIRECTORY_SEPARATOR === '\\' ? 'NUL' : '/dev/null';
        self::$server = proc_open($command, [['pipe', 'r'], ['file', $null, 'w'], ['file', $null, 'w']], $pipes);
        if (!is_resource(self::$server)) {
            self::markTestSkipped('Cannot start the PHP built-in web server.');
        }

        self::$baseUrl = 'http://127.0.0.1:' . $port;

        // Wait until the server accepts connections (max ~5 seconds).
        for ($i = 0; $i < 100; $i++) {
            $connection = @fsockopen('127.0.0.1', $port, $errno, $errstr, 0.1);
            if ($connection !== false) {
                fclose($connection);
                return;
            }
            usleep(50000);
        }

        self::markTestSkipped('The PHP built-in web server did not start.');
    }

    public static function tearDownAfterClass(): void
    {
        if (is_resource(self::$server)) {
            proc_terminate(self::$server);
            proc_close(self::$server);
        }
        self::$server = null;
    }

    /**
     * @param array<string, string> $headers
     * @return array{status: int, headers: array<string, string>, body: string}
     */
    private function request(string $fixture, array $headers = [], ?string $postBody = null): array
    {
        $headerLines = [];
        foreach ($headers as $name => $value) {
            $headerLines[] = $name . ': ' . $value;
        }
        if ($postBody !== null && !isset($headers['Content-Type'])) {
            $headerLines[] = 'Content-Type: application/x-www-form-urlencoded';
        }

        $context = stream_context_create(['http' => [
            'method' => $postBody === null ? 'GET' : 'POST',
            'header' => implode("\r\n", $headerLines),
            'content' => $postBody ?? '',
            'ignore_errors' => true,
            'timeout' => 20,
        ]]);

        $body = file_get_contents(self::$baseUrl . '/' . $fixture . '.php', false, $context);
        $responseHeaders = function_exists('http_get_last_response_headers')
            ? (http_get_last_response_headers() ?? [])
            : ($http_response_header ?? []);

        $status = 0;
        $parsed = [];
        foreach ($responseHeaders as $line) {
            if (preg_match('#^HTTP/\S+\s+(\d{3})#', $line, $match)) {
                $status = (int)$match[1];
            } elseif (strpos($line, ':') !== false) {
                [$name, $value] = explode(':', $line, 2);
                $parsed[strtolower(trim($name))] = trim($value);
            }
        }

        return ['status' => $status, 'headers' => $parsed, 'body' => (string)$body];
    }

    public function testHtmlErrorPage(): void
    {
        $response = $this->request('exception');

        self::assertSame(500, $response['status']);
        self::assertStringStartsWith('text/html', $response['headers']['content-type'] ?? '');
        self::assertStringStartsWith('<!DOCTYPE html>', ltrim($response['body']), 'Partial application output is discarded.');
        self::assertStringContainsString('<title>RuntimeException - Web Fixture', $response['body']);
        self::assertStringContainsString('web &lt;b&gt;failure&lt;/b&gt;', $response['body']);
        self::assertStringNotContainsString('web <b>failure</b>', $response['body']);
        self::assertStringContainsString('<link rel="icon" type="image/svg+xml"', $response['body'], 'The page has the Hitilafu icon.');
        self::assertStringContainsString('class="brand-logo"', $response['body'], 'The page shows the Hitilafu logo.');
        self::assertStringContainsString('<span class="brand-app">Web Fixture</span>', $response['body'], 'The app name is shown next to the logo.');
    }

    public function testJsonForApiRequests(): void
    {
        $response = $this->request('exception', ['Accept' => 'application/json']);

        self::assertSame(500, $response['status']);
        self::assertStringStartsWith('application/json', $response['headers']['content-type'] ?? '');

        $json = json_decode($response['body'], true);
        self::assertIsArray($json);
        self::assertSame('RuntimeException', $json['error']['type']);
        self::assertSame('web <b>failure</b>', $json['error']['message']);
        self::assertNotEmpty($json['error']['trace']);
    }

    public function testJsonForXmlHttpRequests(): void
    {
        $response = $this->request('exception', ['X-Requested-With' => 'XMLHttpRequest']);

        self::assertStringStartsWith('application/json', $response['headers']['content-type'] ?? '');
        self::assertIsArray(json_decode($response['body'], true));
    }

    public function testJsonForPlainFetchRequests(): void
    {
        // What a browser sends for fetch('/url') with no options.
        $response = $this->request('exception', ['Accept' => '*/*', 'Sec-Fetch-Dest' => 'empty', 'Sec-Fetch-Mode' => 'cors']);

        self::assertStringStartsWith('application/json', $response['headers']['content-type'] ?? '');
        self::assertIsArray(json_decode($response['body'], true));
    }

    public function testHtmlForScriptsThatAskForHtml(): void
    {
        // htmx and Turbo fetch HTML fragments and say so in Accept.
        $response = $this->request('exception', ['Accept' => 'text/html, */*', 'Sec-Fetch-Dest' => 'empty']);

        self::assertStringStartsWith('text/html', $response['headers']['content-type'] ?? '');
    }

    public function testHtmlForPageLoads(): void
    {
        $response = $this->request('exception', ['Accept' => 'text/html,application/xhtml+xml,*/*;q=0.8', 'Sec-Fetch-Dest' => 'document']);

        self::assertStringStartsWith('text/html', $response['headers']['content-type'] ?? '');
    }

    public function testJsonForJsonBodies(): void
    {
        $response = $this->request('exception', ['Content-Type' => 'application/json'], '{"order":"A-1042"}');

        self::assertStringStartsWith('application/json', $response['headers']['content-type'] ?? '');
        self::assertIsArray(json_decode($response['body'], true));
    }

    public function testStatusCodeFromException(): void
    {
        $response = $this->request('status_code');

        self::assertSame(404, $response['status']);
        self::assertStringContainsString('page not found', $response['body']);
    }

    public function testProductionModeHidesAllDetails(): void
    {
        $response = $this->request('production');

        self::assertSame(500, $response['status']);
        self::assertStringContainsString('<h1>500</h1>', $response['body']);
        self::assertStringNotContainsString('SECRET_PRODUCTION_MESSAGE', $response['body']);
        self::assertStringNotContainsString('production.php', $response['body']);
        self::assertStringNotContainsString('RuntimeException', $response['body']);
    }

    public function testStatusCodeInJson(): void
    {
        $response = $this->request('status_code', ['Accept' => 'application/json']);

        self::assertSame(404, $response['status']);
        $json = json_decode($response['body'], true);
        self::assertSame(404, $json['error']['status']);
        self::assertSame('page not found', $json['error']['message']);
    }

    public function testProductionPageUsesStatusCode(): void
    {
        $response = $this->request('production_status');

        self::assertSame(404, $response['status']);
        self::assertStringContainsString('<h1>404</h1>', $response['body']);
        self::assertStringContainsString('could not be found', $response['body']);
        self::assertStringNotContainsString('SECRET_MISSING_PAGE_DETAIL', $response['body']);
        self::assertStringNotContainsString('MissingPageForTest', $response['body']);
    }

    public function testProductionJsonForApiRequests(): void
    {
        $response = $this->request('production', ['Accept' => 'application/json']);

        self::assertSame(500, $response['status']);
        self::assertStringStartsWith('application/json', $response['headers']['content-type'] ?? '');
        self::assertSame(['error' => ['status' => 500, 'message' => 'Server Error']], json_decode($response['body'], true));
    }

    public function testProductionJsonUsesStatusCode(): void
    {
        $response = $this->request('production_status', ['Sec-Fetch-Dest' => 'empty']);

        self::assertSame(404, $response['status']);
        self::assertSame(['error' => ['status' => 404, 'message' => 'Not Found']], json_decode($response['body'], true));
    }

    public function testSensitiveValuesAreMasked(): void
    {
        $response = $this->request(
            'redaction',
            ['Cookie' => 'PHPSESSID=SESSION_ID_VALUE; theme=VISIBLE_THEME', 'Authorization' => 'Bearer AUTH_TOKEN_VALUE'],
            http_build_query(['email' => 'VISIBLE_EMAIL', 'password' => 'PASSWORD_VALUE', 'nested' => ['api_token' => 'NESTED_TOKEN_VALUE']])
        );

        // Only the rendered request data matters: drop the source code context.
        $body = preg_replace('#<div class="code-line-content">.*?</div>#s', '', $response['body']);

        foreach (['PASSWORD_VALUE', 'NESTED_TOKEN_VALUE', 'SESSION_ID_VALUE', 'AUTH_TOKEN_VALUE', 'SESSION_SECRET_VALUE', 'SSN_VALUE'] as $secret) {
            self::assertStringNotContainsString($secret, $body, $secret . ' must be masked');
        }
        foreach (['VISIBLE_EMAIL', 'VISIBLE_THEME', 'VISIBLE_LOCALE'] as $visible) {
            self::assertStringContainsString($visible, $body);
        }
        self::assertStringContainsString('********', $body);
    }

    public function testPreviousExceptionsAreShown(): void
    {
        $response = $this->request('previous_chain');

        self::assertSame(2, substr_count($response['body'], 'class="previous-label">Caused by'));
        self::assertStringContainsString('<strong>LogicException</strong>', $response['body']);
        self::assertStringContainsString('<strong>InvalidArgumentException</strong>', $response['body']);
        self::assertLessThan(
            strpos($response['body'], '<strong>InvalidArgumentException</strong>'),
            strpos($response['body'], '<strong>LogicException</strong>'),
            'Causes are listed from the closest to the root cause.'
        );
    }

    public function testEditorLinksAndRelativePaths(): void
    {
        $response = $this->request('editor_links');

        self::assertMatchesRegularExpression('#href="vscode://file/[^"]*editor_links\.php:\d+"#', $response['body']);
        self::assertStringContainsString('<span>tests/fixtures/web/editor_links.php:', $response['body']);
    }

    public function testTraceIdIsShownOnTheErrorPage(): void
    {
        $response = $this->request('exception', ['X-Trace-ID' => '3f9a1c0b7e2d4a56-1765497600000']);

        self::assertStringContainsString('<code>3f9a1c0b7e2d4a56-1765497600000</code>', $response['body']);
    }

    public function testTraceIdLinksToTheTraceUrl(): void
    {
        $response = $this->request('trace_url', ['X-Trace-ID' => '3f9a1c0b7e2d4a56-1765497600000']);

        self::assertStringContainsString(
            'href="http://localhost:8000/trace-detail.html?id=3f9a1c0b7e2d4a56-1765497600000"',
            $response['body']
        );
    }

    public function testTraceIdIsInTheJson(): void
    {
        $response = $this->request('exception', ['Accept' => 'application/json', 'X-Trace-ID' => 'abc-123']);

        self::assertSame('abc-123', json_decode($response['body'], true)['error']['trace_id']);
    }

    public function testNoTraceIdWithoutTheHeader(): void
    {
        $page = $this->request('trace_url');
        $json = json_decode($this->request('exception', ['Accept' => 'application/json'])['body'], true);

        self::assertStringNotContainsString('error-trace-id"', $page['body']);
        self::assertArrayNotHasKey('trace_id', $json['error']);
    }

    public function testAnUnsafeTraceIdIsIgnored(): void
    {
        $page = $this->request('trace_url', ['X-Trace-ID' => '"><script>alert(1)</script>']);
        $json = json_decode($this->request('exception', ['Accept' => 'application/json', 'X-Trace-ID' => 'a b'])['body'], true);

        self::assertStringNotContainsString('<script>alert(1)', $page['body']);
        self::assertStringNotContainsString('error-trace-id"', $page['body']);
        self::assertArrayNotHasKey('trace_id', $json['error']);
    }

    public function testProductionNeverShowsTheTraceId(): void
    {
        $page = $this->request('production', ['X-Trace-ID' => 'abc-123']);
        $json = $this->request('production', ['Accept' => 'application/json', 'X-Trace-ID' => 'abc-123']);

        self::assertStringNotContainsString('abc-123', $page['body']);
        self::assertSame(['error' => ['status' => 500, 'message' => 'Server Error']], json_decode($json['body'], true));
    }

    public function testFailingTemplateFallsBackToPlainText(): void
    {
        $response = $this->request('template_failure');

        self::assertSame(500, $response['status']);
        self::assertStringStartsWith('text/plain', $response['headers']['content-type'] ?? '');
        self::assertStringContainsString('Exception: broken template', $response['body']);
        self::assertStringContainsString('Hitilafu could not render the error page', $response['body']);
    }
}
