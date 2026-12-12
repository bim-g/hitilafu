# Hitilafu - Beautiful PHP Error Handler

A developer-friendly error page renderer inspired by Laravel Ignition, but standalone with no dependencies.

**[Documentation](https://bim-g.github.io/hitilafu/documentation.html)** · **[Live demo](https://bim-g.github.io/hitilafu/demo.html)**

## Features

* Beautiful, modern error pages with dark/light theme
* Stack trace with code context
* Intelligent solution suggestions
* Request and environment information
* Responsive design
* Source code context with the failing line highlighted
* Plain-text report in the CLI and JSON responses for API/AJAX requests, including a plain `fetch()` with no headers

## Installation

```bash
composer require wepesi/hitilafu
```

## Usage

```php
<?php
require_once 'vendor/autoload.php';

use Wepesi\Hitilafu\Hitilafu;

// Register the error handler
Hitilafu::register()
    ->setAppName('My Awesome App')
    ->setTheme('dark'); // or 'light'
```

## Production & sensitive data

The detailed page shows source code, paths, request data, session and environment information.
**Never show it in production**: disable debug mode and a generic page with only the status code (for example "500" or "404") is rendered instead, or a short JSON error for API requests.

```php
Hitilafu::register()
    ->setDebug(getenv('APP_ENV') !== 'production');
```

Values of sensitive keys (passwords, tokens, secrets, `Authorization`/`Cookie` headers, the session cookie, …)
are masked in GET, POST, cookies, session and headers. Add your own keys with `hideKeys()`:

```php
Hitilafu::register()->hideKeys(['ssn', 'iban']);
```

## Editor links & short paths

Click a file location to open it in your editor, and show paths relative to your project:

```php
Hitilafu::register()
    ->setEditor('vscode') // cursor, phpstorm, idea, sublime, atom or 'myeditor://open?file=%file&line=%line'
    ->setBasePath(__DIR__);
```

## Reporting / logging

Register reporters that receive every handled error before the page is rendered (log it, send it to an error tracker, …). Any PSR-3 logger works:

```php
Hitilafu::register()
    ->onError(fn (\Throwable $e) => $logger->error($e->getMessage(), ['exception' => $e]));
```

A reporter that throws never prevents the error page from being shown.

## Request tracing

When a request carries an `X-Trace-ID` header, as sent by tracing tools such as Zamu (`wepesi/zamu`), the error page shows the trace ID under the error location, and the JSON error includes it as `trace_id`. Give a URL with `%id` to link it to the trace:

```php
Hitilafu::register()
    ->onError(fn (\Throwable $e) => Zamu::recordException($e))
    ->setTraceUrl('http://localhost:8000/trace-detail.html?id=%id');
```

Only an ID made of letters, digits and `.`, `_`, `:`, `-` (up to 128 characters) is shown. The production page never shows it.

## Custom Solutions

Add custom solutions for specific error patterns:

```php
Hitilafu::register()
    ->addSolution(
        'mysqli_connect',
        'MySQL Connection Issue',
        'Make sure your MySQL server is running and credentials are correct.',
        [
            ['text' => 'MySQL Docs', 'url' => 'https://dev.mysql.com/doc/']
        ]
    );
```
custom solutions are used based on the application implementation like (plugins, component, models, controllers, ...)

The pattern is matched against the error message and the file path. Plain text is matched case-insensitively
(`'app/models'`, `'Composer\Autoload'` work as written); pass a full delimited regex such as `'#app/(models|controllers)/#i'`
when you need regex features.

![image](/assets/Screenshot%202025-12-02%20135752.png)

## Important: Syntax Error Limitations

### Why Syntax Errors Can't Be Caught

**Syntax errors (parse errors) occur during PHP's compilation phase, BEFORE your code executes.** This means:

1. **Same file syntax errors**: Cannot be caught because PHP parses the entire file before running it
2. **Included file syntax errors**: CAN be caught via `handleShutdown()` when using `include` or `require`

### Example

**This WON'T work** (syntax error in main file):
```php
<?php
Hitilafu::register(); // Handler registered

echo "test"  // Syntax error - handler never runs because file fails to parse
```

**This WILL work** (syntax error in included file):
```php
<?php
// index.php
Hitilafu::register(); // Handler registered successfully

include 'bad_file.php'; // If bad_file.php has syntax errors, handler catches it
```

### Testing Syntax Error Handling

To test syntax error you can check the example file where the is a list of custom example already tested.

```php
<?php
Hitilafu::register();

// This will trigger the error handler
include 'example.php'; // Contains syntax errors
```

![example](/assets/Screenshot%202025-12-02%20153015.png)

## Error Types Handled

* **Runtime Errors**: Division by zero, undefined variables, etc.
* **Exceptions and PHP `Error`s**: Uncaught exceptions, `TypeError`, `DivisionByZeroError`, calls to undefined functions/classes
* **Fatal Errors**: Memory exhaustion, maximum execution time
* **Parse Errors**: In included files (NOT in the main file)
* **Warnings & Notices**: Converted to ErrorException

## Built-in Solutions

The handler provides intelligent solutions for common errors:

* File not found
* Database connection errors
* Undefined variables/functions
* Class not found
* Memory exhausted
* Permission denied
* Syntax errors
* Execution time exceeded

## Changelog

See [CHANGELOG.md](CHANGELOG.md) for what changed in each version.

## License

[Apache License 2.0](LICENSE)

## Development

```bash
composer install
composer test      # PHPUnit, needs PHP 8.2+ for the installed version
composer analyse   # PHPStan static analysis
```
