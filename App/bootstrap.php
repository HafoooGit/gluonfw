<?php
declare(strict_types=1);

use App\Core\App;
use App\Core\Router;
use App\Core\Response;
use App\Core\Session;

require_once __DIR__ . '/Core/helpers.php';

// Errors stay hidden unless .env explicitly selects development
error_reporting(E_ALL);
ini_set('display_errors', '0');
ini_set('log_errors', '1');

// Load .env
require_once __DIR__ . '/Core/EnvLoader.php';
loadEnvAndDefineConstants(dirname(__DIR__));

if (defined('APP_ENV') && APP_ENV === 'development') {
    ini_set('display_errors', '1');
}

// Console commands have no session and no routing
if (PHP_SAPI === 'cli') {
    return;
}

// Start session
Session::start();

// Load route configuration
$routes = require __DIR__ . '/Config/routes.php';

// Create application instance
$app = new App(
    new Router($routes),
    new Response()
);
