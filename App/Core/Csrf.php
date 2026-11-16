<?php
declare(strict_types=1);

namespace App\Core;

/**
 * CSRF protection with one token per session.
 *
 * The token does not change after verification, so parallel Ajax requests,
 * browser tabs and the back button keep working. Call rotate() after login.
 */
final class Csrf
{
    private const KEY = '_csrf';

    public static function token(): string
    {
        $token = Session::get(self::KEY);
        if (!is_string($token) || $token === '') {
            $token = self::rotate();
        }
        return $token;
    }

    /**
     * Replaces the token and returns the new value.
     */
    public static function rotate(): string
    {
        $token = bin2hex(random_bytes(32));
        Session::set(self::KEY, $token);
        return $token;
    }

    public static function verify(?string $token): void
    {
        $stored = Session::get(self::KEY);
        if (!is_string($stored) || $stored === '' || !is_string($token) || !hash_equals($stored, $token)) {
            throw new HttpException(419, 'Invalid CSRF token');
        }
    }

    /**
     * Verifies the token from the X-CSRF-Token header, a form or a JSON body.
     */
    public static function verifyRequest(Request $request): void
    {
        $token = $request->header('X-CSRF-Token') ?? $request->input(self::KEY);

        self::verify(is_string($token) ? $token : null);
    }

    public static function input(): string
    {
        $t = self::token();
        return '<input type="hidden" name="_csrf" value="' . htmlspecialchars($t, ENT_QUOTES) . '">';
    }
}
