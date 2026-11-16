<?php
declare(strict_types=1);

namespace App\Models;

use PDO;
use RuntimeException;

abstract class Model
{
    protected static ?PDO $db = null;

    public function __construct()
    {
        if (self::$db === null) {
            // Uses constants already defined by EnvLoader in bootstrap
            self::$db = new PDO(
                "mysql:host=" . self::config('HOST') . ";dbname=" . self::config('NAME') . ";charset=utf8mb4",
                self::config('USER'),
                self::config('PASS', ''),
                [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
            );
        }
    }

    protected function db(): PDO
    {
        return self::$db;
    }

    /**
     * Reads DB.HOST (constant DB['HOST']) or the older flat form DB_HOST.
     */
    private static function config(string $key, ?string $default = null): string
    {
        $value = defined('DB') && is_array(constant('DB')) ? (constant('DB')[$key] ?? null) : null;

        if ($value === null && defined('DB_' . $key)) {
            $value = constant('DB_' . $key);
        }

        return (string) ($value ?? $default ?? throw new RuntimeException("Missing database setting DB.$key in .env"));
    }
}
