<?php
declare(strict_types=1);

namespace App\Core;

/**
 * Class representing an HTTP request.
 *
 * Provides methods for retrieving information about the current HTTP request,
 * such as the HTTP method, path, headers and body.
 */
final class Request
{
    private bool $jsonParsed = false;
    private mixed $jsonBody = null;

    /**
     * Returns true if the current request was made over HTTPS.
     */
    public static function isSecure(): bool
    {
        $https = $_SERVER['HTTPS'] ?? '';
        return $https !== '' && strtolower((string) $https) !== 'off';
    }

    /**
     * Returns the HTTP method of the current request.
     *
     * @return string HTTP method (e.g. GET, POST, PUT, DELETE)
     */
    public function method(): string
    {
        return $_SERVER['REQUEST_METHOD'] ?? 'GET';
    }

    /**
     * Returns the path from the URL without query parameters.
     *
     * Strips the query string from the URI and trailing slash, keeping
     * the root path as '/'.
     *
     * @return string Normalized request path
     */
    public function path(): string
    {
        $uri = explode('?', $_SERVER['REQUEST_URI'] ?? '/', 2)[0];
        return rtrim($uri, '/') ?: '/';
    }

    public function get(string $key, mixed $default = null): mixed
    {
        return $_GET[$key] ?? $default;
    }

    public function post(string $key, mixed $default = null): mixed
    {
        return $_POST[$key] ?? $default;
    }

    /**
     * Returns a value from POST, a JSON body or GET, in this order.
     */
    public function input(string $key, mixed $default = null): mixed
    {
        return $_POST[$key] ?? $this->json($key) ?? $_GET[$key] ?? $default;
    }

    /**
     * Returns a request header. The name is case-insensitive.
     */
    public function header(string $name, ?string $default = null): ?string
    {
        $key = strtoupper(str_replace('-', '_', $name));

        // PHP exposes these two without the HTTP_ prefix.
        if ($key === 'CONTENT_TYPE' || $key === 'CONTENT_LENGTH') {
            return $_SERVER[$key] ?? $_SERVER['HTTP_' . $key] ?? $default;
        }

        return $_SERVER['HTTP_' . $key] ?? $default;
    }

    /**
     * Returns the raw request body.
     */
    public function body(): string
    {
        return (string) file_get_contents('php://input');
    }

    public function isJson(): bool
    {
        return (bool) preg_match('#^application/(?:[\w.+-]+\+)?json\b#i', (string) $this->header('Content-Type'));
    }

    /**
     * Returns the decoded JSON body, or one of its top-level keys.
     *
     * Returns the default if the request is not JSON.
     *
     * @throws HttpException 400 if the body is not valid JSON
     */
    public function json(?string $key = null, mixed $default = null): mixed
    {
        if (!$this->isJson()) {
            return $default;
        }

        if (!$this->jsonParsed) {
            try {
                $this->jsonBody = json_decode($this->body(), true, 512, JSON_THROW_ON_ERROR);
            } catch (\JsonException) {
                throw new HttpException(400, 'Invalid JSON body');
            }
            $this->jsonParsed = true;
        }

        if ($key === null) {
            return $this->jsonBody ?? $default;
        }

        return is_array($this->jsonBody) ? ($this->jsonBody[$key] ?? $default) : $default;
    }

    /**
     * Returns an uploaded file entry from $_FILES.
     *
     * Check the 'error' item before using the file.
     *
     * @return array<string, mixed>|null
     */
    public function file(string $key): ?array
    {
        return $_FILES[$key] ?? null;
    }

    /**
     * Returns true if the client should receive errors as JSON.
     */
    public function wantsJson(): bool
    {
        return $this->isJson()
            || str_contains(strtolower((string) $this->header('Accept')), 'application/json')
            || strtolower((string) $this->header('X-Requested-With')) === 'xmlhttprequest';
    }
}
