<?php

namespace Wepesi\Hitilafu;

/**
 * Beautiful Error Handler - Developer-Friendly Error Page Renderer
 * Inspired by Laravel Ignition but standalone with no dependencies
 */

use ErrorException;
use Throwable;

class Hitilafu implements HitilafuContract
{
    /** Longer source lines are shortened on the page (minified files). */
    private const MAX_LINE_LENGTH = 500;

    private static ?Hitilafu $instance = null;
    private array $errorData = [];
    private array $customSolutions = [];
    /** @phpstan-ignore property.onlyWritten (read in ErrorTemplate.php) */
    private string $theme = 'dark';
    private string $appName = 'Hitilafu';
    private bool $handling = false;
    private ?\Throwable $currentException = null;
    /** Memory released on shutdown so the page can be rendered after "Allowed memory size exhausted". */
    /** @phpstan-ignore property.onlyWritten (memory set aside, freed when PHP runs out of memory) */
    private ?string $reservedMemory = null;
    private bool $debug = true;
    /** Keys (case-insensitive substrings) whose values are masked in request, session and header data. */
    private array $hiddenKeys = [
        'password', 'passwd', 'pwd', 'secret', 'token', 'api_key', 'apikey', 'api-key',
        'authorization', 'cookie', 'phpsessid', 'csrf', 'xsrf', 'credit_card', 'card_number', 'cvv', 'private_key',
    ];
    private ?string $editor = null;
    private ?string $traceUrl = null;
    private ?string $basePath = null;
    /** @var callable[] */
    private array $reporters = [];
    private bool $registered = false;
    /** PHP cannot unregister shutdown functions, so remember that ours exists. */
    private bool $shutdownRegistered = false;

    private function __construct()
    {
    }

    /**
     * Get singleton instance
     */
    public static function getInstance(): Hitilafu
    {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    /**
     * Register the error handler
     */
    public static function register(): HitilafuContract
    {
        $instance = self::getInstance();

        // Registering twice must not stack handlers or shutdown functions.
        if ($instance->registered) {
            return $instance;
        }

        set_error_handler([$instance, 'handleError']);
        set_exception_handler([$instance, 'handleException']);
        if (!$instance->shutdownRegistered) {
            register_shutdown_function([$instance, 'handleShutdown']);
            $instance->shutdownRegistered = true;
        }
        $instance->registered = true;
        $instance->reservedMemory = str_repeat(' ', 64 * 1024);

        return $instance;
    }

    /**
     * Remove Hitilafu and restore the error and exception handlers that were
     * active before register() (useful in tests, workers, or to hand over to
     * a framework's own handler).
     */
    public static function unregister(): void
    {
        $instance = self::getInstance();
        if (!$instance->registered) {
            return;
        }

        restore_error_handler();
        restore_exception_handler();
        $instance->reservedMemory = null;
        $instance->registered = false;
    }

    /**
     * Whether Hitilafu is currently the active handler.
     */
    public static function isRegistered(): bool
    {
        return self::getInstance()->registered;
    }

    /**
     * Set custom theme
     * @param string $theme 'dark' or 'light'
     * @return HitilafuContract
     */
    public function setTheme(string $theme = 'dark'): HitilafuContract
    {
        $this->theme = in_array($theme, ['dark', 'light']) ? $theme : 'dark';
        return $this;
    }

    /**
     * Set application name
     * @param string $name
     * @return HitilafuContract
     */
    public function setAppName(string $name): HitilafuContract
    {
        $this->appName = $name;
        return $this;
    }

    /**
     * Enable or disable debug mode.
     *
     * In debug mode (default) the detailed error page is shown. With debug
     * disabled a generic "500 - Something went wrong" page is rendered that
     * reveals no source code, paths, request, session or environment data.
     * ALWAYS disable debug mode in production, e.g. setDebug(getenv('APP_ENV') !== 'production').
     */
    public function setDebug(bool $debug): HitilafuContract
    {
        $this->debug = $debug;
        return $this;
    }

    /**
     * Add keys whose values are masked on the error page (GET, POST, cookies,
     * session and headers). Matching is a case-insensitive substring match.
     * @param string[] $keys
     */
    public function hideKeys(array $keys): HitilafuContract
    {
        foreach ($keys as $key) {
            $this->hiddenKeys[] = strtolower((string)$key);
        }
        $this->hiddenKeys = array_values(array_unique($this->hiddenKeys));
        return $this;
    }

    /**
     * Make file locations clickable to open them in an editor.
     * @param string $editor 'vscode', 'cursor', 'phpstorm', 'idea', 'sublime', 'atom',
     *                       or a custom URL template using %file and %line,
     *                       e.g. 'vscode://file/%file:%line'
     */
    public function setEditor(string $editor): HitilafuContract
    {
        $this->editor = $editor;
        return $this;
    }

    /**
     * Link the request's trace ID (X-Trace-ID header) to a tracing tool.
     * @param string $url URL template using %id, e.g.
     *                    'http://localhost:8000/trace-detail.html?id=%id' for Zamu
     */
    public function setTraceUrl(string $url): HitilafuContract
    {
        $this->traceUrl = $url;
        return $this;
    }

    /**
     * The trace ID a tracing tool such as Zamu sent with the request, in the
     * X-Trace-ID header. The header comes from the client: only a short value
     * of letters, digits and . _ : - is used.
     */
    private function traceId(): ?string
    {
        $id = $_SERVER['HTTP_X_TRACE_ID'] ?? null;
        if (!is_string($id) || preg_match('/^[A-Za-z0-9._:-]{1,128}$/', $id) !== 1) {
            return null;
        }
        return $id;
    }

    /**
     * Link to the trace in the tracing tool, or null when no URL is set.
     */
    /** @phpstan-ignore method.unused (called from ErrorTemplate.php) */
    private function traceUrl(string $id): ?string
    {
        if ($this->traceUrl === null || $this->traceUrl === '') {
            return null;
        }
        return str_replace('%id', rawurlencode($id), $this->traceUrl);
    }

    /**
     * Project root: file paths on the page are shown relative to it.
     */
    public function setBasePath(string $path): HitilafuContract
    {
        $this->basePath = rtrim(str_replace('\\', '/', $path), '/');
        return $this;
    }

    /**
     * Build the editor URL for a file and line, or null when no editor is set.
     */
    /** @phpstan-ignore method.unused (called from ErrorTemplate.php) */
    private function editorUrl(string $file, int $line): ?string
    {
        if ($this->editor === null || $this->editor === '' || !is_file($file)) {
            return null;
        }

        $presets = [
            'vscode' => 'vscode://file/%file:%line',
            'cursor' => 'cursor://file/%file:%line',
            'phpstorm' => 'phpstorm://open?file=%file&line=%line',
            'idea' => 'idea://open?file=%file&line=%line',
            'sublime' => 'subl://open?url=file://%file&line=%line',
            'atom' => 'atom://core/open/file?filename=%file&line=%line',
        ];
        $template = $presets[strtolower($this->editor)] ?? $this->editor;

        $path = str_replace('\\', '/', $file);
        $encoded = str_replace('%2F', '/', rawurlencode($path));
        $encoded = str_replace('%3A', ':', $encoded);

        return strtr($template, ['%file' => $encoded, '%line' => (string)max(1, $line)]);
    }

    /**
     * File path as displayed on the page (relative to the base path if set).
     */
    /** @phpstan-ignore method.unused (called from ErrorTemplate.php) */
    private function displayPath(string $file): string
    {
        if ($this->basePath === null || $this->basePath === '') {
            return $file;
        }

        $normalized = str_replace('\\', '/', $file);
        $prefix = $this->basePath . '/';
        $matches = DIRECTORY_SEPARATOR === '\\'
            ? stripos($normalized, $prefix) === 0
            : strpos($normalized, $prefix) === 0;

        return $matches ? substr($normalized, strlen($prefix)) : $file;
    }

    /**
     * Add custom solution for specific error patterns
     * @param string $pattern Text to look for (case-insensitive) in the error message or file path,
     *                        or a full delimited regex such as '#app/models/.*#i'
     * @param string $title Title of the solution
     * @param string $description Description of the solution
     * @param array $links Array of ['text' => '', 'url' => ''] for additional resources
     * @return HitilafuContract
     * 
     */
    public function addSolution(string $pattern, string $title, string $description, array $links = []): HitilafuContract
    {
        $this->customSolutions[] = [
            'pattern' => $pattern,
            'title' => $title,
            'description' => $description,
            'links' => $links
        ];
        return $this;
    }

    /**
     * Register a reporter called with every handled error before the page is
     * rendered: log it, send it to Sentry/Slack, etc. Works with any PSR-3 logger:
     *
     *     ->onError(fn (\Throwable $e) => $logger->error($e->getMessage(), ['exception' => $e]))
     *
     * A reporter that throws never prevents the error page from being shown.
     * @param callable(\Throwable): void $reporter
     */
    public function onError(callable $reporter): HitilafuContract
    {
        $this->reporters[] = $reporter;
        return $this;
    }

    private function report(\Throwable $exception): void
    {
        foreach ($this->reporters as $reporter) {
            try {
                $reporter($exception);
            } catch (\Throwable $reporterError) {
                error_log('Hitilafu reporter failed: ' . $reporterError->getMessage());
            }
        }
    }

    /**
     * Handle regular PHP errors
     * @param int $errno
     * @param string $errstr
     * @param string|null $errfile
     * @param int|null $errline
     * @return bool false to let PHP handle errors outside error_reporting();
     *              otherwise the error is thrown as an ErrorException
     */
    public function handleError(int $errno, string $errstr, ?string $errfile = null, ?int $errline = null)
    {
        // Respect error_reporting() and the @ operator: let PHP handle
        // errors that are not part of the current reporting level.
        if (!(error_reporting() & $errno)) {
            return false;
        }

        // Throw instead of rendering directly so application code can still
        // catch the error; uncaught ones reach handleException().
        throw new ErrorException($errstr, 0, $errno, $errfile, $errline);
    }

    /**
     * Handle uncaught exceptions
     * @param Throwable $exception
     * @return void
     */
    public function handleException(Throwable $exception)
    {
        // An error raised while we are already handling one (e.g. inside the
        // template or a reporter) must not re-enter the renderer.
        if ($this->handling) {
            if ($this->debug) {
                $this->renderFallback($this->currentException ?? $exception, $exception);
            } else {
                $this->renderProductionPage();
            }
            exit(1);
        }

        $this->handling = true;
        $this->currentException = $exception;

        // Report once, before rendering and in production too
        // (reporter failures are swallowed).
        $this->report($exception);

        if (!$this->debug) {
            $this->renderProductionPage($this->resolveStatusCode($exception));
            exit(1);
        }

        try {
            $this->errorData = $this->gatherErrorData($exception);
            $this->render();
        } catch (\Throwable $renderError) {
            $this->renderFallback($exception, $renderError);
        }

        exit(1);
    }

    /**
     * Handle fatal errors on shutdown
     * 
     * IMPORTANT: Parse errors (syntax errors) in the main file cannot be caught
     * because they occur during PHP's compilation phase, before this handler is registered.
     * However, parse errors in files loaded via include/require CAN be caught.
     * 
     * To test parse error handling, create a separate file with syntax errors
     * and include it after registering the handler.
     *
     * @return void
     */
    public function handleShutdown()
    {
        if (!$this->registered) {
            return;
        }

        // Give the handler some room to work if the script died of memory exhaustion.
        $this->reservedMemory = null;

        $error = error_get_last();

        if ($error !== null && stripos($error['message'], 'Allowed memory size') === 0) {
            $this->raiseMemoryLimit();
        }

        if ($error !== null && in_array($error['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR])) {
            $exception = new ErrorException(
                $error['message'],
                0,
                $error['type'],
                $error['file'],
                $error['line']
            );

            $this->handleException($exception);
        }
    }

    /**
     * Raise memory_limit a little above current usage so the error page,
     * which reads source files and request data, can still be built.
     */
    private function raiseMemoryLimit(): void
    {
        $limit = ini_get('memory_limit');
        if ($limit === '-1') {
            return;
        }

        @ini_set('memory_limit', (string)(memory_get_usage(true) + 32 * 1024 * 1024));
    }

    /**
     * Gather all error data
     */
    private function gatherErrorData(\Throwable $exception): array
    {
        return [
            'type' => get_class($exception),
            'message' => $exception->getMessage(),
            'file' => $exception->getFile(),
            'line' => $exception->getLine(),
            'code' => $exception->getCode(),
            'status' => $this->resolveStatusCode($exception),
            'trace' => $this->parseStackTrace($exception),
            'context' => $this->getFileContext($exception->getFile(), $exception->getLine()),
            'request' => $this->getRequestData(),
            'environment' => $this->getEnvironmentData(),
            'solutions' => $this->getSolutions($exception),
            'previous' => $this->getPreviousChain($exception),
            'trace_id' => $this->traceId(),
        ];
    }

    /**
     * Collect the chain of previous exceptions (the root cause is last).
     */
    private function getPreviousChain(\Throwable $exception): array
    {
        $chain = [];
        $seen = [];
        $previous = $exception->getPrevious();

        while ($previous !== null && count($chain) < 20 && !in_array($previous, $seen, true)) {
            $seen[] = $previous;
            $chain[] = [
                'type' => get_class($previous),
                'message' => $previous->getMessage(),
                'file' => $previous->getFile(),
                'line' => $previous->getLine(),
                'code' => $previous->getCode(),
            ];
            $previous = $previous->getPrevious();
        }

        return $chain;
    }

    /**
     * Parse stack trace
     */
    private function parseStackTrace(\Throwable $exception): array
    {
        $trace = $exception->getTrace();
        $parsedTrace = [];

        // Add the exception point as first trace item
        array_unshift($trace, [
            'file' => $exception->getFile(),
            'line' => $exception->getLine(),
            'function' => '{main}',
            'class' => '',
            'type' => ''
        ]);

        foreach ($trace as $index => $item) {
            $file = isset($item['file']) ? $item['file'] : '[internal function]';
            $line = isset($item['line']) ? $item['line'] : 0;

            $parsedTrace[] = [
                'index' => $index,
                'file' => $file,
                'line' => $line,
                'function' => $item['function'],
                'class' => $item['class'] ?? '',
                'type' => $item['type'] ?? '',
                'args' => $this->formatArgs($item['args'] ?? []),
                'context' => $file !== '[internal function]' ? $this->getFileContext($file, $line, 3) : []
            ];
        }

        return $parsedTrace;
    }

    /**
     * Get file context around error line
     */
    private function getFileContext(string $file, int $line, int $context = 10): array
    {
        if ($line < 1 || !is_file($file) || !is_readable($file)) {
            return [];
        }

        // Read only the lines we need instead of loading the whole file into
        // memory for every stack frame (generated or vendor files can be huge).
        $start = max(1, $line - $context);
        $end = $line + $context;
        $result = [];

        try {
            $handle = new \SplFileObject($file, 'r');
            $handle->seek($start - 1);
            if ($handle->key() !== $start - 1) {
                // The file is shorter than expected (changed since it was loaded).
                return [];
            }

            for ($number = $start; $number <= $end && !$handle->eof(); $number++) {
                $current = $handle->current();
                $content = is_string($current) ? rtrim($current, "\r\n") : '';
                if (strlen($content) > self::MAX_LINE_LENGTH) {
                    $content = $this->truncate($content, self::MAX_LINE_LENGTH);
                }

                $result[] = [
                    'number' => $number,
                    'content' => rtrim($content),
                    'highlight' => $number === $line
                ];
                $handle->next();
            }
        } catch (\Throwable $e) {
            return [];
        }

        return $result;
    }

    /**
     * Shorten a string without cutting a multibyte (UTF-8) character in half.
     */
    private function truncate(string $value, int $length): string
    {
        if (function_exists('mb_strlen') && function_exists('mb_substr')) {
            return mb_strlen($value, 'UTF-8') > $length
                ? mb_substr($value, 0, $length, 'UTF-8') . '...'
                : $value;
        }

        if (strlen($value) <= $length) {
            return $value;
        }

        $cut = substr($value, 0, $length);
        // Drop a trailing incomplete UTF-8 sequence.
        $cut = preg_replace('/[\xC0-\xFF][\x80-\xBF]*$/', '', $cut) ?? $cut;
        return $cut . '...';
    }

    /**
     * Format function arguments
     */
    private function formatArgs(array $args): string
    {
        $formatted = [];

        foreach ($args as $arg) {
            if (is_object($arg)) {
                $formatted[] = get_class($arg);
            } elseif (is_array($arg)) {
                $formatted[] = 'Array(' . count($arg) . ')';
            } elseif (is_string($arg)) {
                $formatted[] = '"' . $this->truncate($arg, 50) . '"';
            } elseif (is_bool($arg)) {
                $formatted[] = $arg ? 'true' : 'false';
            } elseif (is_null($arg)) {
                $formatted[] = 'null';
            } elseif (is_float($arg)) {
                $formatted[] = var_export($arg, true);
            } elseif (is_resource($arg) || gettype($arg) === 'resource (closed)') {
                $formatted[] = 'resource(' . get_resource_type($arg) . ')';
            } else {
                $formatted[] = (string)$arg;
            }
        }

        return implode(', ', $formatted);
    }

    /**
     * Get request data
     */
    private function getRequestData(): array
    {
        return [
            'method' => $_SERVER['REQUEST_METHOD'] ?? 'CLI',
            'url' => $this->getCurrentUrl(),
            'get' => $this->redact($_GET),
            'post' => $this->redact($_POST),
            'files' => $_FILES,
            'cookies' => $this->redact($_COOKIE),
            'headers' => $this->redact($this->getHeaders()),
            'session' => isset($_SESSION) ? $this->redact($_SESSION) : []
        ];
    }

    /**
     * Recursively mask values whose key matches one of the hidden keys.
     */
    private function redact(array $data, int $depth = 0): array
    {
        $hidden = $this->hiddenKeys;
        $sessionName = session_name();
        if (is_string($sessionName)) {
            $hidden[] = strtolower($sessionName);
        }

        foreach ($data as $key => $value) {
            $lowerKey = strtolower((string)$key);
            foreach ($hidden as $needle) {
                if ($needle !== '' && strpos($lowerKey, $needle) !== false) {
                    $data[$key] = '********';
                    continue 2;
                }
            }

            if (is_array($value) && $depth < 10) {
                $data[$key] = $this->redact($value, $depth + 1);
            }
        }

        return $data;
    }

    /**
     * Get current URL
     */
    private function getCurrentUrl(): string
    {
        if (php_sapi_name() === 'cli') {
            return 'CLI: ' . implode(' ', $_SERVER['argv'] ?? []);
        }

        $protocol = isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? 'https' : 'http';
        $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
        $uri = $_SERVER['REQUEST_URI'] ?? '/';

        return $protocol . '://' . $host . $uri;
    }

    /**
     * Get HTTP headers
     */
    private function getHeaders(): array
    {
        $headers = [];

        if (function_exists('getallheaders')) {
            $headers = getallheaders();
        } else {
            foreach ($_SERVER as $key => $value) {
                if (substr($key, 0, 5) === 'HTTP_') {
                    $header = str_replace(' ', '-', ucwords(str_replace('_', ' ', strtolower(substr($key, 5)))));
                    $headers[$header] = $value;
                }
            }
        }

        return $headers;
    }

    /**
     * Get environment data
     */
    private function getEnvironmentData(): array
    {
        return [
            'php_version' => PHP_VERSION,
            'server_software' => $_SERVER['SERVER_SOFTWARE'] ?? 'Unknown',
            'os' => PHP_OS,
            'memory_limit' => ini_get('memory_limit'),
            'max_execution_time' => ini_get('max_execution_time'),
            'loaded_extensions' => get_loaded_extensions(),
            'timezone' => date_default_timezone_get(),
            'error_reporting' => error_reporting(),
            'display_errors' => ini_get('display_errors')
        ];
    }

    /**
     * Get solution suggestions
     */
    private function getSolutions(\Throwable $exception): array
    {
        $solutions = [];
        $message = $exception->getMessage();
        $file = $exception->getFile();

        // Check custom solutions first
        foreach ($this->customSolutions as $solution) {
            if (
                $this->matchesPattern($solution['pattern'], $message) ||
                $this->matchesPattern($solution['pattern'], $file)
            ) {
                $solutions[] = $solution;
            }
        }

        // Built-in solution suggestions
        $builtInSolutions = $this->getBuiltInSolutions($exception);
        $solutions = array_merge($solutions, $builtInSolutions);

        return $solutions;
    }

    /**
     * Match a custom solution pattern against a subject.
     *
     * A complete delimited regex (e.g. '#app/models/.*#i') is used as-is;
     * anything else is treated as plain text and matched case-insensitively,
     * so paths with '/' or class names with '\' work without escaping.
     * Invalid regexes never raise a warning, which would re-enter the handler.
     */
    private function matchesPattern(string $pattern, string $subject): bool
    {
        if ($pattern === '') {
            return false;
        }

        if ($this->isDelimitedRegex($pattern)) {
            return $this->silentPregMatch($pattern, $subject) === 1;
        }

        return stripos($subject, $pattern) !== false;
    }

    private function isDelimitedRegex(string $pattern): bool
    {
        $delimiter = $pattern[0];
        if (ctype_alnum($delimiter) || ctype_space($delimiter) || $delimiter === '\\') {
            return false;
        }

        return $this->silentPregMatch($pattern, '') !== false;
    }

    /**
     * preg_match() that never triggers a warning, even while this class is
     * the active error handler.
     * @return int|false
     */
    private function silentPregMatch(string $pattern, string $subject): int|false
    {
        set_error_handler(static function () {
            return true;
        });
        try {
            return preg_match($pattern, $subject);
        } finally {
            restore_error_handler();
        }
    }

    /**
     * Built-in solutions: each entry matches when ALL of its keyword groups
     * are found in the lower-cased message (a group matches if ANY of its
     * keywords is present).
     */
    private const BUILT_IN_SOLUTIONS = [
        [
            'match' => [['no such file', 'failed to open stream', 'file not found']],
            'title' => 'File Not Found',
            'description' => 'The file you\'re trying to access doesn\'t exist. Check the file path and ensure the file exists in the expected location. Verify file permissions and that the path is correct.',
            'link' => ['PHP File System Functions', 'https://www.php.net/manual/en/ref.filesystem.php'],
        ],
        [
            'match' => [['connection'], ['database', 'mysql', 'pgsql']],
            'title' => 'Database Connection Failed',
            'description' => 'Unable to connect to the database. Check your database credentials, ensure the database server is running, and verify that the host and port are correct. Also check firewall settings.',
            'link' => ['PDO Documentation', 'https://www.php.net/manual/en/book.pdo.php'],
        ],
        [
            'match' => [['undefined variable']],
            'title' => 'Undefined Variable',
            'description' => 'You\'re trying to use a variable that hasn\'t been defined yet. Initialize the variable before using it, or check for typos in the variable name.',
            'link' => ['PHP Variables', 'https://www.php.net/manual/en/language.variables.php'],
        ],
        [
            'match' => [['undefined function']],
            'title' => 'Undefined Function',
            'description' => 'The function you\'re calling doesn\'t exist. Check for typos, ensure the function is defined before calling it, or verify that the required extension is loaded.',
            'link' => ['PHP Functions', 'https://www.php.net/manual/en/language.functions.php'],
        ],
        [
            'match' => [['class'], ['not found']],
            'title' => 'Class Not Found',
            'description' => 'The class you\'re trying to use doesn\'t exist or isn\'t loaded. Check the class name for typos, ensure the file containing the class is included, or verify your autoloader configuration.',
            'link' => ['PHP Autoloading', 'https://www.php.net/manual/en/language.oop5.autoload.php'],
        ],
        [
            'match' => [['syntax error', 'parse error']],
            'title' => 'Syntax Error',
            'description' => 'There\'s a syntax error in your code. Check for missing semicolons, unmatched brackets, quotes, or parentheses. Review the code around the error line carefully.',
            'link' => ['PHP Syntax', 'https://www.php.net/manual/en/language.basic-syntax.php'],
        ],
        [
            'match' => [['memory'], ['exhausted']],
            'title' => 'Memory Limit Exceeded',
            'description' => 'Your script has exceeded the memory limit. Increase the memory_limit in php.ini, optimize your code to use less memory, or process data in smaller chunks.',
            'link' => ['Memory Management', 'https://www.php.net/manual/en/ini.core.php#ini.memory-limit'],
        ],
        [
            'match' => [['permission denied']],
            'title' => 'Permission Denied',
            'description' => 'The file or directory doesn\'t have the correct permissions. Check file permissions using chmod/chown, ensure the web server user has access, and verify directory ownership.',
            'link' => ['File Permissions', 'https://www.php.net/manual/en/function.chmod.php'],
        ],
        [
            'match' => [['maximum execution time']],
            'title' => 'Execution Time Exceeded',
            'description' => 'Your script took too long to execute. Increase max_execution_time in php.ini, optimize slow operations, or use set_time_limit() for long-running tasks.',
            'link' => ['Execution Time', 'https://www.php.net/manual/en/function.set-time-limit.php'],
        ],
    ];

    /**
     * Get built-in solution suggestions
     */
    private function getBuiltInSolutions(\Throwable $exception): array
    {
        $message = strtolower($exception->getMessage());
        $solutions = [];

        foreach (self::BUILT_IN_SOLUTIONS as $solution) {
            foreach ($solution['match'] as $anyOf) {
                $found = false;
                foreach ($anyOf as $keyword) {
                    if (strpos($message, $keyword) !== false) {
                        $found = true;
                        break;
                    }
                }
                if (!$found) {
                    continue 2;
                }
            }

            $solutions[] = [
                'title' => $solution['title'],
                'description' => $solution['description'],
                'links' => [
                    ['text' => $solution['link'][0], 'url' => $solution['link'][1]]
                ]
            ];
        }

        return $solutions;
    }

    /**
     * Generic error page for production: no technical details at all.
     * API and script requests get the same information as JSON.
     */
    private function renderProductionPage(int $status = 500): void
    {
        $this->clearOutputBuffers();

        [$title, $message] = self::productionMessage($status);

        if ($this->wantsJson()) {
            if (!headers_sent()) {
                http_response_code($status);
                header('Content-Type: application/json; charset=UTF-8');
            }
            echo json_encode(['error' => ['status' => $status, 'message' => $title]], JSON_UNESCAPED_SLASHES);
            return;
        }

        if (!headers_sent()) {
            http_response_code($status);
            header('Content-Type: text/html; charset=UTF-8');
        }

        $appName = htmlspecialchars($this->appName, ENT_QUOTES, 'UTF-8');
        $title = htmlspecialchars($title, ENT_QUOTES, 'UTF-8');
        $message = htmlspecialchars($message, ENT_QUOTES, 'UTF-8');
        echo <<<HTML
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{$title} - {$appName}</title>
    <style>
        body { margin: 0; min-height: 100vh; display: flex; align-items: center; justify-content: center;
               font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
               background: #f7f7f8; color: #1f2328; }
        .box { text-align: center; padding: 40px; }
        h1 { font-size: 64px; margin: 0; color: #d1242f; }
        p { font-size: 18px; color: #59636e; }
    </style>
</head>
<body>
    <div class="box">
        <h1>{$status}</h1>
        <p>{$message}</p>
    </div>
</body>
</html>
HTML;
    }

    /**
     * Render the error page
     */
    private function render(): void
    {
        // Discard any partial output of the application so the error output
        // is not mixed into half-rendered HTML.
        $this->clearOutputBuffers();

        if (PHP_SAPI === 'cli' || PHP_SAPI === 'phpdbg') {
            $this->renderText();
            return;
        }

        if ($this->wantsJson()) {
            $this->renderJson();
            return;
        }

        // Render into a buffer first: if the template fails half-way, nothing
        // broken is sent and the plain-text fallback takes over.
        ob_start();
        try {
            include __DIR__ . '/ErrorTemplate.php';
            $html = ob_get_clean();
        } catch (\Throwable $e) {
            ob_end_clean();
            throw $e;
        }

        // Set appropriate headers
        if (!headers_sent()) {
            http_response_code($this->errorData['status'] ?? 500);
            header('Content-Type: text/html; charset=UTF-8');
        }

        echo $html;
    }

    /**
     * Minimal plain-text output used when the error page itself cannot be rendered.
     */
    private function renderFallback(\Throwable $original, ?\Throwable $renderError = null): void
    {
        $this->clearOutputBuffers();

        if (!headers_sent()) {
            http_response_code(500);
            header('Content-Type: text/plain; charset=UTF-8');
        }

        echo get_class($original) . ': ' . $original->getMessage() . PHP_EOL
            . 'in ' . $original->getFile() . ':' . $original->getLine() . PHP_EOL . PHP_EOL
            . $original->getTraceAsString() . PHP_EOL;

        if ($renderError !== null && $renderError !== $original) {
            echo PHP_EOL . 'Hitilafu could not render the error page: '
                . get_class($renderError) . ': ' . $renderError->getMessage()
                . ' in ' . $renderError->getFile() . ':' . $renderError->getLine() . PHP_EOL;
        }
    }

    private function clearOutputBuffers(): void
    {
        while (ob_get_level() > 0) {
            if (!@ob_end_clean()) {
                break;
            }
        }
    }

    /**
     * Convert any request/session value into a printable string.
     * @param mixed $value
     */
    /**
     * @param mixed $value
     * @phpstan-ignore method.unused (called from ErrorTemplate.php)
     */
    private function stringifyValue($value): string
    {
        if (is_string($value)) {
            return $value;
        }
        if ($value === null || is_bool($value)) {
            return var_export($value, true);
        }
        if (is_scalar($value)) {
            return (string)$value;
        }
        if (is_object($value) && method_exists($value, '__toString')) {
            return (string)$value;
        }
        if (is_object($value) && !($value instanceof \JsonSerializable)) {
            return get_class($value) . ' object';
        }

        $json = json_encode($value, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_PARTIAL_OUTPUT_ON_ERROR);
        return $json !== false ? $json : gettype($value);
    }

    /**
     * Whether the client wants JSON: API calls and requests made by scripts
     * (fetch, XHR), as opposed to a browser loading a page.
     */
    private function wantsJson(): bool
    {
        $accept = strtolower($_SERVER['HTTP_ACCEPT'] ?? '');
        $requestedWith = strtolower($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '');

        if ($requestedWith === 'xmlhttprequest'
            || strpos($accept, 'application/json') !== false
            || strpos($accept, '+json') !== false) {
            return true;
        }

        // A script that explicitly asks for HTML (htmx, Turbo, pjax) gets HTML.
        if (strpos($accept, 'text/html') !== false) {
            return false;
        }

        // Browsers mark fetch() and XHR requests with "Sec-Fetch-Dest: empty"
        // (page loads send "document"), so a plain fetch() that sends no Accept
        // header still gets JSON. Sent over HTTPS and to localhost only.
        $fetchDest = strtolower($_SERVER['HTTP_SEC_FETCH_DEST'] ?? '');
        if ($fetchDest === 'empty') {
            return true;
        }

        // A request that sent a JSON body expects a JSON answer.
        $contentType = strtolower($_SERVER['CONTENT_TYPE'] ?? $_SERVER['HTTP_CONTENT_TYPE'] ?? '');

        return strpos($contentType, 'application/json') !== false
            || strpos($contentType, '+json') !== false;
    }

    /**
     * Compact stack trace (no source context) for text and JSON output.
     */
    private function compactTrace(): array
    {
        $frames = [];
        foreach ($this->errorData['trace'] as $frame) {
            $frames[] = [
                'file' => $frame['file'],
                'line' => $frame['line'],
                'function' => $frame['class'] . $frame['type'] . $frame['function'],
            ];
        }
        return $frames;
    }

    /**
     * JSON error response for API / AJAX requests.
     */
    private function renderJson(): void
    {
        $status = $this->errorData['status'] ?? 500;

        if (!headers_sent()) {
            http_response_code($status);
            header('Content-Type: application/json; charset=UTF-8');
        }

        $error = [
            'status' => $status,
            'type' => $this->errorData['type'],
            'message' => $this->errorData['message'],
            'code' => $this->errorData['code'],
            'file' => $this->errorData['file'],
            'line' => $this->errorData['line'],
            'trace' => $this->compactTrace(),
            'solutions' => array_map(static function (array $solution) {
                return ['title' => $solution['title'], 'description' => $solution['description']];
            }, $this->errorData['solutions']),
        ];
        if (($this->errorData['trace_id'] ?? null) !== null) {
            $error['trace_id'] = $this->errorData['trace_id'];
        }

        echo json_encode([
            'error' => $error,
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_PARTIAL_OUTPUT_ON_ERROR);
    }

    /**
     * Plain-text report for the command line.
     */
    private function renderText(): void
    {
        $data = $this->errorData;
        $out = PHP_EOL . ' ' . $data['type'] . PHP_EOL
            . ' ' . $data['message'] . PHP_EOL . PHP_EOL
            . ' at ' . $data['file'] . ':' . $data['line'] . PHP_EOL;

        foreach ($data['context'] as $line) {
            $out .= ($line['highlight'] ? ' > ' : '   ')
                . str_pad((string)$line['number'], 5, ' ', STR_PAD_LEFT) . ' | ' . $line['content'] . PHP_EOL;
        }

        $out .= PHP_EOL . ' Stack trace:' . PHP_EOL;
        foreach ($this->compactTrace() as $index => $frame) {
            $location = $frame['file'] . ($frame['line'] ? ':' . $frame['line'] : '');
            $out .= sprintf('  #%d %s %s', $index, $location, $frame['function']) . PHP_EOL;
        }

        foreach ($data['solutions'] as $solution) {
            $out .= PHP_EOL . ' Solution: ' . $solution['title'] . PHP_EOL . '   ' . $solution['description'] . PHP_EOL;
        }

        if (defined('STDERR')) {
            fwrite(STDERR, $out . PHP_EOL);
        } else {
            echo $out . PHP_EOL;
        }
    }

    /**
     * Title and visitor-facing sentence for the production page. Generic on
     * purpose: nothing here comes from the exception.
     *
     * @return array{0: string, 1: string}
     */
    private static function productionMessage(int $status): array
    {
        $messages = [
            400 => ['Bad Request', 'The request could not be understood.'],
            401 => ['Unauthorized', 'You need to sign in to see this page.'],
            403 => ['Forbidden', 'You do not have permission to see this page.'],
            404 => ['Not Found', 'The page you are looking for could not be found.'],
            405 => ['Method Not Allowed', 'This page does not accept this kind of request.'],
            419 => ['Page Expired', 'The page has expired. Refresh it and try again.'],
            429 => ['Too Many Requests', 'Too many requests. Wait a moment and try again.'],
            503 => ['Service Unavailable', 'The service is temporarily unavailable. Please try again later.'],
        ];

        if (isset($messages[$status])) {
            return $messages[$status];
        }

        return $status < 500
            ? ['Request Error', 'The request could not be completed.']
            : ['Server Error', 'Something went wrong. Please try again later.'];
    }

    /**
     * HTTP status to send: exceptions exposing getStatusCode() (the common
     * convention, e.g. Symfony's HttpException) choose their own 4xx/5xx
     * status; everything else is a 500.
     */
    private function resolveStatusCode(\Throwable $exception): int
    {
        if (method_exists($exception, 'getStatusCode')) {
            try {
                $status = $exception->getStatusCode();
            } catch (\Throwable $e) {
                return 500;
            }
            if (is_int($status) && $status >= 400 && $status <= 599) {
                return $status;
            }
        }

        return 500;
    }
}