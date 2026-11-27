# Changelog

All notable changes to this project are documented in this file.
The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/).

## [0.1.0] - Unreleased

Initial release.

### Features

- MVC structure with a router supporting parameterized routes such as `/users/(:num:id)`.
- `Request`: `input()` (POST, JSON, GET), `json()`, `header()`, `file()`, `body()`, `isJson()`, `wantsJson()`, `isSecure()`.
- `Response`: JSON, redirects, `file()` and `stream()` without loading data into memory, `reset()`.
- Safe redirects: protocol-relative URLs, backslash variants and other hosts are rejected.
- `Session` with secure cookie defaults, `close()` to release the lock and `regenerate()` to change the session ID.
- CSRF protection: `Csrf::verifyRequest()` reads the token from the `X-CSRF-Token` header, a form field or a JSON body; `Csrf::rotate()` after login.
- Errors as JSON for API clients (`{"error": {"status": …, "message": …}}`), HTML error pages otherwise.
- Errors are displayed only with `APP_ENV=development`.
- HSTS over HTTPS, configurable with `APP_HSTS`.
- `__()` translation helper with `sprintf()` arguments.
- Optional `Model` for database access.
- Console entry point `bin/cli.php` with commands in `App/Config/commands.php`.
- Test suite without dependencies: `php tests/run.php` or `composer test`.
- Interactive setup after `composer create-project` (environment, default language, available languages, database); rerun with `composer configure`. Defaults are used with `--no-interaction`.
- `APP_ENV` defaults to `production`, `APP_DEFAULT_LANG` to `en`, new `APP_LANGS` to `en`; missing keys or a missing `.env` fall back to these values.

[0.1.0]: https://github.com/HafoooGit/gluonfw/releases/tag/v0.1.0
