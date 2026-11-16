<?php
declare(strict_types=1);

// Web entry point of the test application. It uses the real App, Router and Response.

spl_autoload_register(static function (string $class): void {
    $root = dirname(__DIR__, 2);
    $map = ['App\\' => $root . '/App/', 'Tests\\Fixtures\\' => __DIR__ . '/'];
    foreach ($map as $prefix => $dir) {
        if (str_starts_with($class, $prefix)) {
            $file = $dir . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
            if (is_file($file)) {
                require $file;
            }
        }
    }
});

use App\Core\App;
use App\Core\Response;
use App\Core\Router;
use App\Core\Session;
use Tests\Fixtures\TestController as T;

require_once dirname(__DIR__, 2) . '/App/Core/helpers.php';

// Each test request selects its own environment.
define('APP_ENV', $_SERVER['HTTP_X_TEST_ENV'] ?? 'production');
if (isset($_SERVER['HTTP_X_TEST_HSTS'])) {
    define('APP_HSTS', $_SERVER['HTTP_X_TEST_HSTS']);
}
if (isset($_SERVER['HTTP_X_TEST_HTTPS'])) {
    $_SERVER['HTTPS'] = $_SERVER['HTTP_X_TEST_HTTPS'];
}

ini_set('display_errors', '0');
ini_set('log_errors', '0');

Session::start();

$get = [
    '/users/(:num:id)'             => 'user',
    '/two/(:any:a)/(:num:b)'       => 'two',
    '/a.b/(:any:x)'                => 'dotted',
    '/bad-utf8'                    => 'badUtf8',
    '/nan'                         => 'nan',
    '/redirect-evil'               => 'redirectEvil',
    '/redirect-self'               => 'redirectSelf',
    '/boom'                        => 'boom',
    '/denied'                      => 'denied',
    '/boom-after-header'           => 'boomAfterHeader',
    '/broken-view'                 => 'brokenView',
    '/fast'                        => 'fast',
    '/slow-locked'                 => 'slowLocked',
    '/slow-closed'                 => 'slowClosed',
    '/token'                       => 'token',
    '/download'                    => 'download',
    '/missing-file'                => 'missingFile',
    '/session/set'                 => 'sessionSet',
    '/session/get'                 => 'sessionGet',
    '/session/closed-set'          => 'sessionClosedSet',
    '/session/regenerate'          => 'sessionRegenerate',
    '/session/destroy'             => 'sessionDestroy',
];
$post = [
    '/csrf-plain'   => 'csrfPlain',
    '/csrf-request' => 'csrfRequest',
    '/echo'         => 'echoInput',
    '/upload'       => 'upload',
];

$routes = ['GET' => [], 'POST' => []];
foreach ($get as $path => $action) {
    $routes['GET'][$path] = [T::class, $action];
}
foreach ($post as $path => $action) {
    $routes['POST'][$path] = [T::class, $action];
}

(new App(new Router($routes), new Response()))->run();
