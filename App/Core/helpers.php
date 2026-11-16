<?php
declare(strict_types=1);

use App\Core\Lang;

/**
 * Escapes a value for HTML output.
 */
function e(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/**
 * Returns a translation. Further arguments are passed to sprintf().
 */
function __(string $key, mixed ...$args): string
{
    return Lang::get($key, ...$args);
}
