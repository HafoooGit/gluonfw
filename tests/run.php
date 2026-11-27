<?php
declare(strict_types=1);

/**
 * Test suite without external dependencies: php tests/run.php
 *
 * Unit tests run in this process. HTTP tests send real requests to PHP's built-in
 * server, and project tests use a temporary copy with the real entry points.
 */

error_reporting(E_ALL);

$root = dirname(__DIR__);

spl_autoload_register(static function (string $class) use ($root): void {
    if (str_starts_with($class, 'App\\')) {
        $file = $root . '/App/' . str_replace('\\', '/', substr($class, 4)) . '.php';
        if (is_file($file)) {
            require $file;
        }
    }
});

require_once $root . '/App/Core/helpers.php';
require_once $root . '/App/Core/EnvLoader.php';

use App\Core\HttpException;
use App\Core\Lang;
use App\Core\Request;
use App\Core\Response;
use App\Core\Router;

$passed = 0;
$failed = 0;
$skipped = 0;

function test(string $name, callable $body): void
{
    global $passed, $failed;
    try {
        $body();
        $passed++;
        echo "  ok    $name\n";
    } catch (Throwable $e) {
        $failed++;
        echo "  FAIL  $name\n        " . get_class($e) . ': ' . $e->getMessage() . "\n";
    }
}

function skip(string $name, string $reason): void
{
    global $skipped;
    $skipped++;
    echo "  skip  $name ($reason)\n";
}

function same(mixed $expected, mixed $actual, string $label = ''): void
{
    if ($expected !== $actual) {
        throw new RuntimeException(sprintf(
            '%sexpected %s, got %s',
            $label === '' ? '' : "$label: ",
            var_export($expected, true),
            var_export($actual, true)
        ));
    }
}

function truthy(mixed $value, string $label): void
{
    if (!$value) {
        throw new RuntimeException($label);
    }
}

function removeTree(string $path): void
{
    if (is_dir($path) && !is_link($path)) {
        foreach (scandir($path) as $item) {
            if ($item !== '.' && $item !== '..') {
                removeTree($path . '/' . $item);
            }
        }
        rmdir($path);
    } elseif (file_exists($path)) {
        unlink($path);
    }
}

function copyTree(string $from, string $to): void
{
    if (is_dir($from)) {
        mkdir($to, 0777, true);
        foreach (scandir($from) as $item) {
            if ($item !== '.' && $item !== '..') {
                copyTree($from . '/' . $item, $to . '/' . $item);
            }
        }
    } else {
        copy($from, $to);
    }
}

function startServer(string $docRoot, string $script, array $env, array $iniOptions = []): array
{
    $probe = stream_socket_server('tcp://127.0.0.1:0');
    $port = (int) substr(strrchr(stream_socket_get_name($probe, false), ':'), 1);
    fclose($probe);

    $command = [PHP_BINARY];
    foreach ($iniOptions as $option) {
        $command[] = '-d';
        $command[] = $option;
    }
    array_push($command, '-S', "127.0.0.1:$port", '-t', $docRoot, $script);

    $null = PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null';
    $process = proc_open($command, [['file', $null, 'r'], ['file', $null, 'w'], ['file', $null, 'w']], $pipes, $docRoot, $env + getenv());

    for ($i = 0; $i < 100; $i++) {
        $socket = @fsockopen('127.0.0.1', $port, $errno, $error, 0.2);
        if ($socket) {
            fclose($socket);
            return [$process, "http://127.0.0.1:$port"];
        }
        usleep(100000);
    }

    throw new RuntimeException('The test server did not start.');
}

function stopServer($process): void
{
    proc_terminate($process);
    proc_close($process);
}

/**
 * @return array{status: int, headers: list<string>, body: string}
 */
function http(string $url, array $options = []): array
{
    $headers = $options['headers'] ?? [];
    if (isset($options['cookie'])) {
        $headers[] = 'Cookie: ' . $options['cookie'];
    }

    $context = stream_context_create(['http' => [
        'method'          => $options['method'] ?? 'GET',
        'header'          => implode("\r\n", $headers),
        'content'         => $options['body'] ?? '',
        'ignore_errors'   => true,
        'follow_location' => 0,
        'timeout'         => 20,
        'proxy'           => '',
    ]]);

    $body = file_get_contents($url, false, $context);
    $responseHeaders = $http_response_header ?? [];

    return [
        'status'  => (int) (explode(' ', $responseHeaders[0] ?? 'HTTP/1.1 0')[1] ?? 0),
        'headers' => $responseHeaders,
        'body'    => (string) $body,
    ];
}

function headerValue(array $response, string $name): ?string
{
    foreach ($response['headers'] as $line) {
        if (stripos($line, $name . ':') === 0) {
            return trim(substr($line, strlen($name) + 1));
        }
    }
    return null;
}

/**
 * Returns the last session cookie value set by the response, or null.
 */
function sessionCookie(array $response): ?string
{
    $value = null;
    foreach ($response['headers'] as $line) {
        if (preg_match('/^Set-Cookie:\s*PHPSESSID=([^;]*)/i', $line, $m)) {
            $value = $m[1];
        }
    }
    return $value;
}

function jsonBody(array $response): mixed
{
    return json_decode($response['body'], true, 512, JSON_THROW_ON_ERROR);
}

function requestFor(string $method, string $path): Request
{
    $_SERVER['REQUEST_METHOD'] = $method;
    $_SERVER['REQUEST_URI'] = $path;
    return new Request();
}

echo "\nUnit tests\n";

test('router: exact route', function () {
    $router = new Router(['GET' => ['/' => ['C', 'home']]]);
    same(['C', 'home', []], $router->match(requestFor('GET', '/')));
});

test('router: parameters', function () {
    $router = new Router(['GET' => ['/u/(:num:id)/p/(:any:slug)' => ['C', 'show']]]);
    same(['C', 'show', ['id' => '42', 'slug' => 'a-b']], $router->match(requestFor('GET', '/u/42/p/a-b')));
});

test('router: num accepts digits only and any stops at a slash', function () {
    $router = new Router(['GET' => ['/u/(:num:id)' => ['C', 'n'], '/p/(:any:s)' => ['C', 'a']]]);
    foreach (['/u/abc', '/u/42/x', '/p/a/b', '/x/u/42'] as $path) {
        try {
            $router->match(requestFor('GET', $path));
            throw new RuntimeException("$path should not match");
        } catch (HttpException $e) {
            same(404, $e->statusCode, $path);
        }
    }
});

test('redirect: allows internal targets', function () {
    $_SERVER['HTTP_HOST'] = 'example.com:8080';
    foreach (['/a', 'a/b', '/a?x=http://evil.example', '?page=2', 'http://example.com:8080/a', 'HTTP://EXAMPLE.COM:8080/'] as $url) {
        same($url, (function () use ($url) {
            (new Response())->redirect($url);
            return $url;
        })(), $url);
    }
    $_SERVER['HTTP_HOST'] = 'example.com';
    (new Response())->redirect('https://example.com/secure');
    (new Response())->redirect('http://example.com/');
});

test('redirect: blocks external and unsafe targets', function () {
    $_SERVER['HTTP_HOST'] = 'example.com';
    $unsafe = [
        '//evil.example', '\\\\evil.example', '/\\evil.example', '\\/evil.example',
        'https://evil.example', 'https:evil.example', 'https:/evil.example', 'https://example.com@evil.example/',
        'https://example.com.evil.example/', 'https://example.com:8080/', 'javascript:alert(1)',
        'data:text/html,x', "/\t/evil.example", " //evil.example", "/a\r\nX-Injected: 1", '',
    ];
    foreach ($unsafe as $url) {
        try {
            (new Response())->redirect($url);
        } catch (InvalidArgumentException) {
            continue;
        }
        throw new RuntimeException('Not blocked: ' . var_export($url, true));
    }
});

test('Request::isSecure', function () {
    foreach ([[null, false], ['', false], ['off', false], ['OFF', false], ['on', true], ['1', true]] as [$value, $expected]) {
        if ($value === null) {
            unset($_SERVER['HTTPS']);
        } else {
            $_SERVER['HTTPS'] = $value;
        }
        same($expected, Request::isSecure(), var_export($value, true));
    }
    unset($_SERVER['HTTPS']);
});

test('translation helper __() uses sprintf arguments', function () {
    Lang::load(['TEST_GREETING' => 'Hello, %s!']);
    same('Hello, Adam!', __('TEST_GREETING', 'Adam'));
    same('MISSING_KEY', __('missing_key'));
});

test('installer validates environment and language codes', function () {
    same('production', App\Core\Installer::validateEnvironment(' Prod '));
    same('development', App\Core\Installer::validateEnvironment('dev'));
    same('pt-BR', App\Core\Installer::validateLanguage('pt_br'));
    same('sk', App\Core\Installer::validateLanguage('SK'));
    same('en,sk,de', App\Core\Installer::validateLanguageList('sk, de,sk,', 'en'));
    same('en', App\Core\Installer::validateLanguageList('', 'en'));
    foreach ([fn () => App\Core\Installer::validateEnvironment('staging'), fn () => App\Core\Installer::validateLanguage('english')] as $invalid) {
        try {
            $invalid();
            throw new LogicException('Invalid input should be rejected.');
        } catch (InvalidArgumentException) {
        }
    }
});

test('installer output is read back by the .env loader', function () {
    $dir = sys_get_temp_dir() . '/fwtest_inst_' . bin2hex(random_bytes(4));
    mkdir($dir);
    $env = App\Core\Installer::render([
        'APP_ENV' => 'development', 'APP_DEFAULT_LANG' => 'sk', 'APP_LANGS' => 'sk,en',
        'DB.HOST' => 'localhost', 'DB.NAME' => 'inst_db', 'DB.USER' => 'root', 'DB.PASS' => 'a b#"c"',
    ]);
    file_put_contents($dir . '/.env', str_replace(['APP_ENV', 'APP_DEFAULT_LANG', 'APP_LANGS', 'DB.'], ['INST_ENV', 'INST_LANG', 'INST_LANGS', 'INSTDB.'], $env));
    loadEnvAndDefineConstants($dir);
    removeTree($dir);

    same('development', INST_ENV);
    same('sk', INST_LANG);
    same('sk,en', INST_LANGS);
    same('a b#"c"', INSTDB['PASS']);
    truthy(!str_contains(App\Core\Installer::render([]), "\nDB.HOST"), 'Without a database the DB lines stay commented.');
});

test('.env dot notation works for Model', function () use ($root) {
    $dir = sys_get_temp_dir() . '/fwtest_env_' . bin2hex(random_bytes(4));
    mkdir($dir);
    file_put_contents($dir . '/.env', "DB.HOST=dbhost\nDB.NAME=dbname\nDB.USER=dbuser\nDB.PASS=\"p=a#ss\"\n");
    loadEnvAndDefineConstants($dir);
    removeTree($dir);

    $config = new ReflectionMethod(App\Models\Model::class, 'config');
    $config->setAccessible(true);
    same('dbhost', $config->invoke(null, 'HOST'));
    same('p=a#ss', $config->invoke(null, 'PASS'));
    try {
        $config->invoke(null, 'MISSING');
        throw new LogicException('A missing setting should be reported.');
    } catch (RuntimeException $e) {
        truthy(str_contains($e->getMessage(), 'DB.MISSING'), 'The message should name the setting.');
    }
});

echo "\nHTTP tests\n";

$work = sys_get_temp_dir() . '/fwtest_' . bin2hex(random_bytes(4));
mkdir($work . '/sessions', 0777, true);

// 20 MB is sent by a server limited to 8 MB of memory.
$bigFile = $work . '/big.bin';
$handle = fopen($bigFile, 'wb');
for ($i = 0; $i < 20; $i++) {
    fwrite($handle, str_repeat('x', 1024 * 1024));
}
fclose($handle);

// The view directory is fixed, so the test adds and removes a temporary view.
$viewName = 'fwtest_' . bin2hex(random_bytes(4));
$viewFile = $root . '/App/views/' . $viewName . '.php';
file_put_contents($viewFile, "PARTIAL-VIEW-OUTPUT<?php throw new RuntimeException('view failed');");

$project = $work . '/project';
$serverProcess = null;
$projectProcess = null;

register_shutdown_function(static function () use (&$serverProcess, &$projectProcess, $viewFile, $work): void {
    foreach ([$serverProcess, $projectProcess] as $process) {
        if (is_resource($process)) {
            stopServer($process);
        }
    }
    @unlink($viewFile);
    removeTree($work);
});

$parallel = PHP_OS_FAMILY !== 'Windows'; // PHP_CLI_SERVER_WORKERS is not available on Windows

[$serverProcess, $base] = startServer(
    __DIR__ . '/fixtures',
    __DIR__ . '/fixtures/server.php',
    ['PHP_CLI_SERVER_WORKERS' => '4', 'TEST_FILE' => $bigFile, 'TEST_VIEW' => $viewName],
    ['session.save_path=' . $work . '/sessions', 'memory_limit=8M']
);

test('route parameter reaches the controller', function () use ($base) {
    $response = http("$base/users/42");
    same(200, $response['status']);
    same(['id' => '42'], jsonBody($response));
});

test('several parameters keep their order', function () use ($base) {
    same(['abc', '7'], jsonBody(http("$base/two/abc/7")));
});

test('a dot in a route is literal', function () use ($base) {
    same(200, http("$base/a.b/z")['status']);
    same(404, http("$base/aXb/z")['status']);
});

test('invalid UTF-8 does not empty a JSON response', function () use ($base) {
    $response = http("$base/bad-utf8");
    same(200, $response['status']);
    same("Pr\u{FFFD}loha", jsonBody($response)['subject']);
});

test('data that cannot be encoded becomes an error', function () use ($base) {
    $response = http("$base/nan", ['headers' => ['Accept: application/json']]);
    same(500, $response['status']);
    same(500, jsonBody($response)['error']['status']);
});

test('redirect blocks //evil over HTTP', function () use ($base) {
    $response = http("$base/redirect-evil");
    same(500, $response['status']);
    same(null, headerValue($response, 'Location'));
});

test('redirect works on a non-standard port', function () use ($base) {
    $response = http("$base/redirect-self");
    same(302, $response['status']);
    same("$base/fast", headerValue($response, 'Location'));
});

test('errors are JSON for API clients', function () use ($base) {
    foreach (['Accept: application/json', 'X-Requested-With: XMLHttpRequest', 'Content-Type: application/json'] as $header) {
        $response = http("$base/denied", ['headers' => [$header]]);
        same(403, $response['status'], $header);
        same(['error' => ['status' => 403, 'message' => 'No <b>access</b>']], jsonBody($response), $header);
    }
});

test('errors are escaped HTML for browsers', function () use ($base) {
    $response = http("$base/denied", ['headers' => ['Accept: text/html']]);
    same(403, $response['status']);
    same('<h1>No &lt;b&gt;access&lt;/b&gt;</h1>', $response['body']);
});

test('production hides the details of an uncaught exception', function () use ($base) {
    $response = http("$base/boom");
    same(500, $response['status']);
    same('<h1>Internal Server Error</h1>', $response['body']);
});

test('development shows the details of an uncaught exception', function () use ($base) {
    $response = http("$base/boom", ['headers' => ['X-Test-Env: development']]);
    same(500, $response['status']);
    truthy(str_contains($response['body'], 'secret dsn'), 'The message should be visible.');
});

test('an error removes headers of the abandoned response', function () use ($base) {
    $response = http("$base/boom-after-header");
    same(500, $response['status']);
    same(null, headerValue($response, 'Content-Disposition'));
});

test('a failed view does not leak into the error page', function () use ($base) {
    $response = http("$base/broken-view");
    same(500, $response['status']);
    truthy(!str_contains($response['body'], 'PARTIAL-VIEW-OUTPUT'), 'Partial output was sent.');
});

test('CSRF token works repeatedly', function () use ($base) {
    $first = http("$base/token");
    $cookie = 'PHPSESSID=' . sessionCookie($first);
    $token = jsonBody($first)['token'];
    $form = ['Content-Type: application/x-www-form-urlencoded'];
    foreach ([1, 2, 3] as $attempt) {
        $response = http("$base/csrf-plain", ['method' => 'POST', 'cookie' => $cookie, 'headers' => $form, 'body' => "_csrf=$token"]);
        same(200, $response['status'], "attempt $attempt");
    }
});

test('CSRF rejects a wrong or missing token', function () use ($base) {
    $first = http("$base/token");
    $cookie = 'PHPSESSID=' . sessionCookie($first);
    $form = ['Content-Type: application/x-www-form-urlencoded'];
    same(419, http("$base/csrf-plain", ['method' => 'POST', 'cookie' => $cookie, 'headers' => $form, 'body' => '_csrf=wrong'])['status']);
    same(419, http("$base/csrf-plain", ['method' => 'POST', 'cookie' => $cookie, 'headers' => $form, 'body' => ''])['status']);
    same(419, http("$base/csrf-request", ['method' => 'POST', 'cookie' => $cookie, 'headers' => ['X-CSRF-Token: wrong']])['status']);
    same(419, http("$base/csrf-request", ['method' => 'POST', 'headers' => ['X-CSRF-Token: ']])['status']);
});

test('CSRF token is read from a header, form and JSON', function () use ($base) {
    $first = http("$base/token");
    $cookie = 'PHPSESSID=' . sessionCookie($first);
    $token = jsonBody($first)['token'];
    $variants = [
        ['headers' => ["X-CSRF-Token: $token"]],
        ['headers' => ['Content-Type: application/x-www-form-urlencoded'], 'body' => "_csrf=$token"],
        ['headers' => ['Content-Type: application/json'], 'body' => json_encode(['_csrf' => $token])],
    ];
    foreach ($variants as $i => $variant) {
        same(200, http("$base/csrf-request", ['method' => 'POST', 'cookie' => $cookie] + $variant)['status'], "variant $i");
    }
});

test('request exposes JSON and headers', function () use ($base) {
    $response = http("$base/echo?a=from-get", [
        'method'  => 'POST',
        'headers' => ['Content-Type: application/json; charset=utf-8', 'X-Custom: yes'],
        'body'    => '{"a":"from-json","n":1}',
    ]);
    same([
        'input'  => 'from-json',
        'json'   => ['a' => 'from-json', 'n' => 1],
        'header' => 'yes',
        'type'   => 'application/json; charset=utf-8',
    ], jsonBody($response));
});

test('input keeps POST before GET', function () use ($base) {
    $response = http("$base/echo?a=from-get", [
        'method'  => 'POST',
        'headers' => ['Content-Type: application/x-www-form-urlencoded'],
        'body'    => 'a=from-post',
    ]);
    same('from-post', jsonBody($response)['input']);
    same('from-get', jsonBody(http("$base/echo?a=from-get", ['method' => 'POST']))['input']);
});

test('invalid JSON returns 400', function () use ($base) {
    $response = http("$base/echo", ['method' => 'POST', 'headers' => ['Content-Type: application/json'], 'body' => '{bad']);
    same(400, $response['status']);
    same('Invalid JSON body', jsonBody($response)['error']['message']);
});

test('uploaded file is available', function () use ($base) {
    $boundary = 'fwtestboundary';
    $body = "--$boundary\r\nContent-Disposition: form-data; name=\"doc\"; filename=\"a.txt\"\r\n"
        . "Content-Type: text/plain\r\n\r\nhello\r\n--$boundary--\r\n";
    $response = http("$base/upload", ['method' => 'POST', 'headers' => ["Content-Type: multipart/form-data; boundary=$boundary"], 'body' => $body]);
    same(['name' => 'a.txt', 'size' => 5], jsonBody($response));
});

test('a 20 MB file is sent with an 8 MB memory limit', function () use ($base, $bigFile) {
    $response = http("$base/download");
    same(200, $response['status']);
    same(filesize($bigFile), strlen($response['body']));
    same((string) filesize($bigFile), headerValue($response, 'Content-Length'));
    same(
        'attachment; filename="Pr__loha _1_.bin"; filename*=UTF-8\'\'' . rawurlencode('Príloha "1".bin'),
        headerValue($response, 'Content-Disposition')
    );
});

test('a missing file returns 404', function () use ($base) {
    same(404, http("$base/missing-file")['status']);
});

if ($parallel) {
    test('an open session blocks a parallel request (control)', function () use ($base) {
        $cookie = 'PHPSESSID=' . sessionCookie(http("$base/fast"));
        same(['locked', true], ['locked', parallelWait($base, '/slow-locked', $cookie) > 0.7]);
    });

    test('Session::close releases the lock', function () use ($base) {
        $cookie = 'PHPSESSID=' . sessionCookie(http("$base/fast"));
        $wait = parallelWait($base, '/slow-closed', $cookie);
        truthy($wait < 0.5, sprintf('The parallel request waited %.2f s.', $wait));
    });
} else {
    skip('session lock', 'parallel server is not available on Windows');
}

/**
 * Starts a slow request and measures a parallel request in the same session.
 */
function parallelWait(string $base, string $path, string $cookie): float
{
    $url = parse_url($base);
    $socket = fsockopen($url['host'], $url['port']);
    fwrite($socket, "GET $path HTTP/1.1\r\nHost: {$url['host']}\r\nCookie: $cookie\r\nConnection: close\r\n\r\n");
    usleep(300000);

    $start = microtime(true);
    same(200, http("$base/fast", ['cookie' => $cookie])['status']);
    $elapsed = microtime(true) - $start;

    stream_get_contents($socket);
    fclose($socket);

    return $elapsed;
}

test('session stays writable after close', function () use ($base) {
    $cookie = 'PHPSESSID=' . sessionCookie(http("$base/session/set"));
    same(200, http("$base/session/closed-set", ['cookie' => $cookie])['status']);
    same('after-close', jsonBody(http("$base/session/get", ['cookie' => $cookie]))['v']);
});

test('a new session survives close and reopen', function () use ($base) {
    $response = http("$base/session/closed-set");
    $cookie = 'PHPSESSID=' . sessionCookie($response);
    same('after-close', jsonBody(http("$base/session/get", ['cookie' => $cookie]))['v']);
});

test('regenerate changes the ID and keeps the data', function () use ($base) {
    $old = sessionCookie(http("$base/session/set"));
    $response = http("$base/session/regenerate", ['cookie' => "PHPSESSID=$old"]);
    $new = sessionCookie($response);
    truthy($new !== null && $new !== $old, 'The ID should change.');
    same('one', jsonBody(http("$base/session/get", ['cookie' => "PHPSESSID=$new"]))['v']);
    truthy(jsonBody(http("$base/session/get", ['cookie' => "PHPSESSID=$old"]))['v'] === null, 'The old ID should be invalid.');
});

test('destroy deletes the session and its cookie', function () use ($base) {
    $id = sessionCookie(http("$base/session/set"));
    $response = http("$base/session/destroy", ['cookie' => "PHPSESSID=$id"]);
    same(200, $response['status']);
    truthy(in_array(sessionCookie($response), ['', 'deleted'], true), 'The last cookie should delete the session.');
    same(null, jsonBody(http("$base/session/get", ['cookie' => "PHPSESSID=$id"]))['v']);
});

test('HSTS follows HTTPS and configuration', function () use ($base) {
    $hsts = fn (array $headers) => headerValue(http("$base/fast", ['headers' => $headers]), 'Strict-Transport-Security');
    same(null, $hsts([]));
    same(null, $hsts(['X-Test-Https: off']));
    same('max-age=31536000', $hsts(['X-Test-Https: on']));
    same('max-age=60; includeSubDomains', $hsts(['X-Test-Https: on', 'X-Test-Hsts: max-age=60; includeSubDomains']));
    same(null, $hsts(['X-Test-Https: on', 'X-Test-Hsts: off']));
});

test('other security headers are always sent', function () use ($base) {
    $response = http("$base/fast");
    same('nosniff', headerValue($response, 'X-Content-Type-Options'));
    same('SAMEORIGIN', headerValue($response, 'X-Frame-Options'));
});

echo "\nProject tests\n";

mkdir($project);
foreach (['App', 'bin', 'public'] as $directory) {
    copyTree($root . '/' . $directory, $project . '/' . $directory);
}
copy($root . '/.env.example', $project . '/.env');
removeTree($project . '/App/views/' . $viewName . '.php');

// Replaces Composer's autoloader, so the suite works without Composer.
mkdir($project . '/vendor');
file_put_contents($project . '/vendor/autoload.php', <<<'PHP'
<?php
spl_autoload_register(static function (string $class): void {
    if (str_starts_with($class, 'App\\')) {
        require dirname(__DIR__) . '/App/' . str_replace('\\', '/', substr($class, 4)) . '.php';
    }
});
PHP);

mkdir($project . '/App/Commands');
file_put_contents($project . '/App/Commands/TestCommand.php', <<<'PHP'
<?php
namespace App\Commands;
final class TestCommand {
    public function hello(string $name): int { echo "Hello $name, session=" . session_status(); return 0; }
    public function code(): int { return 7; }
    public function boom(): void { throw new \RuntimeException('command failed'); }
}
PHP);
file_put_contents($project . '/App/Config/commands.php', <<<'PHP'
<?php
use App\Commands\TestCommand as T;
return ['hello' => [T::class, 'hello'], 'code' => [T::class, 'code'], 'boom' => [T::class, 'boom']];
PHP);

function cli(string $project, array $arguments): array
{
    $process = proc_open(
        array_merge([PHP_BINARY, $project . '/bin/cli.php'], $arguments),
        [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']],
        $pipes,
        $project
    );
    fclose($pipes[0]);
    $out = stream_get_contents($pipes[1]);
    $err = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    return ['out' => (string) $out, 'err' => (string) $err, 'code' => proc_close($process)];
}

test('CLI lists commands', function () use ($project) {
    $result = cli($project, []);
    same(0, $result['code']);
    truthy(str_contains($result['out'], 'hello'), 'The command list is missing.');
});

test('CLI runs a command without a session', function () use ($project) {
    $result = cli($project, ['hello', 'World']);
    same(0, $result['code']);
    same('Hello World, session=' . PHP_SESSION_NONE, $result['out']);
});

test('CLI returns exit codes and reports failures', function () use ($project) {
    same(7, cli($project, ['code'])['code']);
    same(1, cli($project, ['unknown'])['code']);
    $result = cli($project, ['boom']);
    same(1, $result['code']);
    truthy(str_contains($result['err'], 'command failed'), 'The error should go to stderr.');
});

test('bin/ is not inside the web root', function () use ($project) {
    truthy(!file_exists($project . '/public/cli.php') && !file_exists($project . '/public/bin'), 'The console entry is public.');
});

test('a missing .env does not display errors', function () use ($project) {
    $copy = $project . '_noenv';
    copyTree($project, $copy);
    unlink($copy . '/.env');
    $process = proc_open(
        [PHP_BINARY, '-d', 'display_errors=1', '-d', 'log_errors=0', '-r', 'require "App/bootstrap.php"; echo "display=", ini_get("display_errors");'],
        [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']],
        $pipes,
        $copy
    );
    fclose($pipes[0]);
    $out = (string) stream_get_contents($pipes[1]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    proc_close($process);
    removeTree($copy);
    same('display=0', trim($out));
});

[$projectProcess, $projectBase] = startServer($project . '/public', $project . '/public/index.php', ['PHP_CLI_SERVER_WORKERS' => '2']);

test('the real front controller serves the welcome page', function () use ($projectBase) {
    $response = http("$projectBase/");
    same(200, $response['status']);
    same(null, headerValue($response, 'Strict-Transport-Security'));
    truthy(sessionCookie($response) !== null, 'The web request should start a session.');
});

test('the real front controller returns 404', function () use ($projectBase) {
    same(404, http("$projectBase/does-not-exist")['status']);
});

echo "\n$passed passed, $failed failed, $skipped skipped\n";
exit($failed === 0 ? 0 : 1);
