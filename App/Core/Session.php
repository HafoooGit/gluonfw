<?php
declare(strict_types=1);

namespace App\Core;

/**
 * PHP session manager.
 */
final class Session
{
    public static function start(): void {
        if (session_status() === PHP_SESSION_NONE) {
            session_start([
                'cookie_httponly' => true,
                'cookie_secure' => Request::isSecure(), // Only when running on HTTPS
                'cookie_samesite' => 'Lax',
                'use_strict_mode' => true
            ]);
        }
    }

    /**
     * Saves the session and releases its lock.
     *
     * PHP holds the lock until the end of the request, so other requests of the
     * same user wait for it. Call this before slow work. The data stays readable;
     * set() and remove() open the session again.
     */
    public static function close(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }
    }

    public static function get(string $key, mixed $default = null): mixed
    {
        return $_SESSION[$key] ?? $default;
    }

    public static function set(string $key, mixed $value): void
    {
        self::start();
        $_SESSION[$key] = $value;
    }

    public static function has(string $key): bool
    {
        return isset($_SESSION[$key]);
    }

    public static function remove(string $key): void
    {
        self::start();
        unset($_SESSION[$key]);
    }

    /**
     * Changes the session ID. Call this after login to prevent session fixation.
     */
    public static function regenerate(): void
    {
        self::start();
        session_regenerate_id(true);
    }

    public static function destroy(): void
    {
        self::start();

        $_SESSION = [];
        $name = session_name();
        $params = session_get_cookie_params();

        session_destroy();

        if (ini_get('session.use_cookies')) {
            setcookie($name, '', [
                'expires'  => time() - 42000,
                'path'     => $params['path'],
                'domain'   => $params['domain'],
                'secure'   => $params['secure'],
                'httponly' => $params['httponly'],
                'samesite' => $params['samesite'],
            ]);
        }
    }
}
