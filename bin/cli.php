<?php
declare(strict_types=1);

/**
 * Console entry point, e.g. for cron. Not accessible from the web server.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit(1);
}

require_once __DIR__ . '/../vendor/autoload.php';
require_once __DIR__ . '/../App/bootstrap.php';

$commands = require __DIR__ . '/../App/Config/commands.php';
$name = $argv[1] ?? null;

if ($name === null) {
    echo "Usage: php bin/cli.php <command> [arguments]\n\nCommands:\n";
    foreach (array_keys($commands) as $command) {
        echo "  $command\n";
    }
    exit(0);
}

if (!isset($commands[$name])) {
    fwrite(STDERR, "Unknown command: $name\n");
    exit(1);
}

try {
    [$class, $method] = $commands[$name];
    $result = (new $class())->$method(...array_slice($argv, 2));
    exit(is_int($result) ? $result : 0);
} catch (Throwable $e) {
    fwrite(STDERR, (string) $e . "\n");
    exit(1);
}
