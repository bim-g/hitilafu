# Changelog

All notable changes to Hitilafu are listed here. The format follows
[Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and versions follow
[Semantic Versioning](https://semver.org/).

## [Unreleased]

### Added
- The error page and the JSON error show the request's trace ID, from the `X-Trace-ID` header sent by tracing tools such as Zamu, and `setTraceUrl()` links it to the trace (#53).

## [0.2.0] - 2026-12-12

### Upgrade notes
- **Script requests get JSON.** A `fetch()` call that used to receive the HTML error page now receives JSON. Code that read the HTML from such a response should read the JSON instead.
- **API requests in production get JSON** instead of the HTML production page, with the same status code.

### Added
- The error page shows the Hitilafu logo and the app name in a top bar, and the Hitilafu icon in the browser tab (#41).
- A plain `fetch()` with no extra headers now gets the JSON error instead of the HTML page. Requests are recognised by the browser's `Sec-Fetch-Dest: empty` header, sent over HTTPS and to `localhost`, or by a JSON request body. Requests that ask for HTML, such as htmx and Turbo, still get HTML (#42, #43).
- In production, API and JavaScript requests get a short JSON error, `{"error": {"status": 500, "message": "Server Error"}}`, instead of the HTML page (#44, #45).
- Documentation website with a live demo: https://bim-g.github.io/hitilafu/ (#39, #40).

### Fixed
- JSON responses and the production page always answered with status 500. They now use the status from `getStatusCode()`, the JSON body includes it as `"status"`, and the production page shows a matching message such as "The page you are looking for could not be found." (#44, #45).

### Changed
- The theme button sits in the new top bar instead of floating over the error header, and is a real button that works from the keyboard (#41).
- `handleError()` is documented as returning `bool`, in the class and in `HitilafuContract`; it already returned `false` for errors outside `error_reporting()` (#48, #49).

### Development
- PHPStan static analysis at level 8, run with `composer analyse` and in CI (#48, #49).
- GitHub Actions updated to versions that run on Node.js 24 (#46, #47).

## [0.1.0] - 2026-12-11

Makes the handler reliable on PHP 8 and safe to leave installed in production, and adds output for the command line and APIs, logging hooks and editor links.

### Upgrade notes
- **Turn off debug mode in production** with `setDebug(false)`. The detailed page shows source code, paths, request data and the session.
- **Warnings and notices can be caught.** `handleError()` throws an `ErrorException` instead of showing the page at once, so a surrounding `catch (Exception $e)` now catches it. Errors silenced with `@` or left out of `error_reporting()` are ignored.
- **Solution patterns are plain text**, matched without regard to case. Pass a regular expression with delimiters, such as `'#app/(models|controllers)/#i'`, to use one.
- **The command line gets plain text** on standard error, and API requests get JSON.
- **`HitilafuContract` has new methods.** This only affects classes that implement it themselves.

### Fixed
- PHP `Error`s such as `TypeError` and `DivisionByZeroError` crashed the handler instead of showing the page (#4, #5).
- Every notice, warning and deprecation stopped the script, even when silenced with `@` or excluded by `error_reporting()` (#6, #7).
- A solution pattern containing `/` replaced the real error with a `preg_match()` warning (#8, #9).
- An error while rendering made the handler call itself again; partial application output was mixed into the page; objects in the session broke the page (#10, #11).
- Running out of memory never showed the page (#12, #13).

### Security
- Production mode with `setDebug(false)`: a generic error page with no technical details (#14, #15).
- Passwords, tokens, secrets, `Authorization` and `Cookie` headers and the session cookie are masked; add keys with `hideKeys()` (#14, #15).

### Added
- Plain-text report on the command line and JSON responses for API requests (#16, #17).
- "Caused by" chain of previous exceptions (#18, #19).
- `onError()` to send errors to a logger or error tracker, in production too (#20, #21).
- `unregister()` and `isRegistered()`; calling `register()` twice no longer stacks handlers (#22, #23).
- HTTP status from exceptions that provide `getStatusCode()` (#24, #25).
- `setEditor()` links file locations to your editor; `setBasePath()` shortens paths (#26, #27).

### Changed
- Only the needed source lines are read for each stack frame, and long lines and arguments are shortened safely (#28, #29).
- Typed code; built-in solutions moved to a data table (#30, #31).
- License declared as `Apache-2.0` with the full license text; development files are left out of the Composer package (#32, #33).
- PHPUnit 10+ test suite and CI on PHP 8.0 to 8.4 (#34, #35, #38).

## [0.0.1] - 2025-12-02

First release.

[Unreleased]: https://github.com/bim-g/hitilafu/compare/0.2.0...HEAD
[0.2.0]: https://github.com/bim-g/hitilafu/compare/0.1.0...0.2.0
[0.1.0]: https://github.com/bim-g/hitilafu/compare/0.0.1...0.1.0
[0.0.1]: https://github.com/bim-g/hitilafu/releases/tag/0.0.1
