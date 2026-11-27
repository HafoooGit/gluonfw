# GluonFW

A minimal PHP microframework. No magic, no bloat — just routing, controllers, views, and a few security essentials.

**Author:** [Hafooo](https://hafooo.com)
**License:** MIT

---

## Requirements

- PHP **^8.1**
- Apache with `mod_rewrite` (or equivalent front-controller setup)
- No external dependencies for the core

---

## Installation

```bash
composer create-project hafooo/gluonfw myproject
cd myproject
```

After the files are installed, a short setup asks for the configuration and writes `.env`:

```
Environment (production/development) [production]:
Default language [en]:
Available languages, comma separated [en]:
Configure a database? [y/N]
```

Press Enter to accept the value in brackets. With `--no-interaction` (or when no terminal is available) all defaults are used without asking. Run the setup again later with `composer configure`.

Point your web server document root to the `public/` directory. Open the project in a browser — the welcome page confirms the framework is running.

---

## Project structure

```
myproject/
├── App/
│   ├── Config/
│   │   ├── commands.php        # Console commands
│   │   └── routes.php          # Route definitions
│   ├── Controllers/
│   │   └── GluonfwController.php
│   ├── Core/                   # Framework core (do not modify)
│   │   ├── App.php
│   │   ├── Controller.php
│   │   ├── Csrf.php
│   │   ├── EnvLoader.php
│   │   ├── helpers.php         # e(), __()
│   │   ├── HttpException.php
│   │   ├── Installer.php       # Setup run by Composer
│   │   ├── Lang.php
│   │   ├── Request.php
│   │   ├── Response.php
│   │   ├── Router.php
│   │   ├── Session.php
│   │   └── View.php
│   ├── Models/
│   │   └── Model.php           # Base PDO model
│   ├── views/
│   │   ├── layouts/
│   │   │   ├── main.php
│   │   │   └── blank.php
│   │   └── partials/
│   │       └── head.php
│   └── bootstrap.php
├── bin/
│   └── cli.php                 # Console entry point
├── public/
│   ├── index.php               # Front controller (web root)
│   └── .htaccess
├── tests/
├── .env                        # Not versioned
└── .env.example
```

---

## Configuration

Settings live in `.env`, created by the installer (`composer configure`) or copied by hand from `.env.example`. Values are exposed as PHP constants.

```ini
# production hides error details, development shows them
APP_ENV=production
APP_DEFAULT_LANG=en
# Available languages, comma separated
APP_LANGS=en,sk

# HSTS value sent over HTTPS. Use off to disable it.
# APP_HSTS=max-age=31536000; includeSubDomains

# Database (only if using Model)
DB.HOST=localhost
DB.NAME=mydb
DB.USER=root
DB.PASS=
```

| Key | Default | Description |
|---|---|---|
| `APP_ENV` | `production` | `development` displays error details |
| `APP_DEFAULT_LANG` | `en` | Language code, e.g. `en`, `sk`, `pt-BR` |
| `APP_LANGS` | `en` | Available languages as a comma separated string |

If `.env` or one of these keys is missing, the default is used. Dot-notation keys (`DB.HOST`) are grouped into a single array constant `DB['HOST']`. Values containing spaces, quotes or `#` are wrapped in double quotes.

---

## Routing

Define routes in `App/Config/routes.php`:

```php
return [
    'GET' => [
        '/'             => [App\Controllers\HomeController::class, 'index'],
        '/users/(:num:id)' => [App\Controllers\UserController::class, 'show'],
        '/posts/(:any:slug)' => [App\Controllers\PostController::class, 'show'],
    ],
    'POST' => [
        '/users' => [App\Controllers\UserController::class, 'store'],
    ],
];
```

Route parameter types:

| Syntax | Matches | Example |
|---|---|---|
| `(:num:id)` | Digits only | `/users/42` |
| `(:any:slug)` | Any non-slash string | `/posts/hello-world` |

A missing route throws `HttpException(404)`, which the framework handles automatically.

---

## Controllers

Extend `App\Core\Controller`. Every action must return a `Response` instance.

```php
<?php
namespace App\Controllers;

use App\Core\Controller;
use App\Core\Response;

final class UserController extends Controller
{
    public function show(string $id): Response
    {
        return $this->view('users/show', ['id' => $id]);
    }

    public function store(): Response
    {
        $name = $this->request->post('name', '');
        // ...
        return $this->redirect('/users');
    }

    public function api(): Response
    {
        return $this->json(['status' => 'ok']);
    }
}
```

Available in every controller:

| Method | Description |
|---|---|
| `$this->request->get($key)` | GET parameter |
| `$this->request->post($key)` | POST parameter |
| `$this->request->input($key)` | POST, JSON body or GET |
| `$this->request->json($key)` | Decoded JSON body or its key; invalid JSON returns 400 |
| `$this->request->header($name)` | Request header |
| `$this->request->file($key)` | Uploaded file entry from `$_FILES` |
| `$this->request->body()` | Raw request body |
| `$this->request->method()` | HTTP method string |
| `$this->request->path()` | Normalized URL path |
| `$this->view($view, $data, $layout)` | Render view → Response |
| `$this->json($data, $status)` | JSON response |
| `$this->redirect($url, $code)` | Redirect (internal only) |
| `$this->response->file($path, $name, $type, $inline)` | Send a file without loading it into memory |
| `$this->response->stream($callback)` | Send output of a callback without keeping it in memory |

JSON responses replace invalid UTF-8 with U+FFFD. Validate the path before passing it to `file()`.

---

## Views

View files live in `App/views/`. Pass data as an associative array — keys become variables inside the template.

```php
// Controller
return $this->view('users/show', ['name' => 'Alice'], 'main');
```

```php
<!-- App/views/users/show.php -->
<h1><?= e($name) ?></h1>
```

Use the global `e()` helper to escape output (`htmlspecialchars` wrapper). If a view throws an exception, its partial output is discarded.

**Layouts** live in `App/views/layouts/`. The rendered view is passed as `$content`:

```php
<!-- App/views/layouts/main.php -->
<!DOCTYPE html>
<html lang="<?= e(APP_DEFAULT_LANG) ?>">
<head><?php require __DIR__ . '/../partials/head.php'; ?></head>
<body><?= $content ?></body>
</html>
```

Built-in layouts: `main` (full HTML5), `blank` (raw output, no wrapper).

---

## Session

```php
use App\Core\Session;

Session::set('user_id', 42);
$id  = Session::get('user_id');
$has = Session::has('user_id');
Session::remove('user_id');
Session::regenerate(); // new ID, call after login
Session::close();      // saves the session and releases its lock
Session::destroy();    // deletes the session and its cookie
```

PHP keeps the session locked until the request ends, and other requests of the same user wait for it. Call `Session::close()` before slow work. The data stays readable, and `set()` or `remove()` open the session again. `file()` and `stream()` close it automatically.

Cookies are configured with `httponly`, `samesite=Lax`, `use_strict_mode`. `secure` flag is set automatically when HTTPS is detected.

---

## CSRF

```php
use App\Core\Csrf;

// In a view form:
<?= Csrf::input() ?>

// In a POST controller action:
Csrf::verify($this->request->post('_csrf'));   // throws HttpException(419) on failure

// For Ajax: reads the X-CSRF-Token header, form field or JSON key
Csrf::verifyRequest($this->request);
```

Token is 64-character hex (`random_bytes(32)`), stored in session, and stays valid for the whole session, so parallel requests work. Call `Csrf::rotate()` with `Session::regenerate()` after login.

---

## Language / Translations

```php
use App\Core\Lang;

Lang::load(['GREETING' => 'Hello, %s!']);

echo __('greeting', 'Alice');  // Hello, Alice!
```

Translation keys are uppercased and defined as PHP constants. Falls back to the key name if not defined.

---

## Security headers

Sent automatically on every response:

```
X-Frame-Options: SAMEORIGIN
X-Content-Type-Options: nosniff
Referrer-Policy: strict-origin-when-cross-origin
```

Over HTTPS, the framework also sends `Strict-Transport-Security: max-age=31536000`. Use `APP_HSTS` in `.env` to change the value, or `APP_HSTS=off` to disable it.

Override any header via `$this->response->header($key, $value)` before returning from the controller.

---

## HTTP errors

Throw `HttpException` from anywhere — the framework catches it and sends the appropriate HTTP status:

```php
use App\Core\HttpException;

throw new HttpException(403, 'Access denied.');
throw new HttpException(404, 'Not found.');
```

Clients that send `Accept: application/json`, `X-Requested-With: XMLHttpRequest` or a JSON body receive:

```json
{"error": {"status": 403, "message": "Access denied."}}
```

Other clients receive an HTML page. Other exceptions are logged and return status 500; their details are shown only with `APP_ENV=development`.

---

## Console commands

Define commands in `App/Config/commands.php`:

```php
return [
    'mail:sync' => [App\Commands\MailCommand::class, 'sync'],
];
```

Run them from the console or cron. Arguments are passed as strings, and an integer return value becomes the exit code:

```bash
php bin/cli.php mail:sync inbox
```

---

## Tests

```bash
php tests/run.php
```

The suite needs no dependencies. It starts PHP's built-in server and sends real HTTP requests. The session lock tests are skipped on Windows.

---

## License

MIT © [Hafooo](https://hafooo.com)