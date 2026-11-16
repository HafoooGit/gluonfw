<?php
declare(strict_types=1);

namespace App\Core;

/**
 * Class representing an HTTP response.
 */
final class Response
{
    private int $status = 200;
    private array $headers = [];
    private string $body = '';

    /** @var (callable(): void)|null */
    private $stream = null;

    public function status(int $code): self
    {
        $this->status = $code;
        return $this;
    }

    public function header(string $key, string $value): self
    {
        $this->headers[$key] = $value;
        return $this;
    }

    public function body(string $content): self
    {
        $this->body = $content;
        $this->stream = null;
        return $this;
    }

    public function html(string $content, int $status = 200): self
    {
        return $this
            ->status($status)
            ->header('Content-Type', 'text/html; charset=UTF-8')
            ->body($content);
    }

    /**
     * Invalid UTF-8 is replaced with U+FFFD. Data that cannot be encoded
     * throws a JsonException instead of producing an empty response.
     */
    public function json(mixed $data, int $status = 200): self
    {
        $flags = JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR;

        return $this
            ->status($status)
            ->header('Content-Type', 'application/json; charset=UTF-8')
            ->body(json_encode($data, $flags));
    }

    public function redirect(string $url, int $code = 302): self
    {
        if (!$this->isInternalUrl($url)) {
            throw new \InvalidArgumentException('External redirects are not allowed.');
        }

        return $this
            ->status($code)
            ->header('Location', $url);
    }

    /**
     * Sends the output of a callback without keeping it in memory.
     *
     * @param callable(): void $writer Writes the body using echo, readfile, ...
     */
    public function stream(callable $writer): self
    {
        $this->body = '';
        $this->stream = $writer;
        return $this;
    }

    /**
     * Sends a file without loading it into memory.
     *
     * @param string      $path        Path on the disk; validate it before calling this method
     * @param string|null $name        Name offered to the browser
     * @param string      $contentType MIME type of the file
     * @param bool        $inline      Display in the browser instead of downloading
     * @throws HttpException 404 if the file is not readable
     */
    public function file(
        string $path,
        ?string $name = null,
        string $contentType = 'application/octet-stream',
        bool $inline = false
    ): self {
        if (!is_file($path) || !is_readable($path)) {
            throw new HttpException(404, '404 – File Not Found');
        }

        return $this
            ->header('Content-Type', $contentType)
            ->header('Content-Length', (string) filesize($path))
            ->header('Content-Disposition', $this->contentDisposition($name ?? basename($path), $inline))
            ->stream(static function () use ($path): void {
                readfile($path);
            });
    }

    /**
     * Clears the prepared response, e.g. when an error replaces it.
     */
    public function reset(): self
    {
        foreach (array_keys($this->headers) as $key) {
            header_remove($key);
        }

        $this->status = 200;
        $this->headers = [];
        $this->body = '';
        $this->stream = null;

        return $this;
    }

    public function send(): void
    {
        http_response_code($this->status);

        $securityHeaders = [
            'X-Frame-Options'        => 'SAMEORIGIN',
            'X-Content-Type-Options' => 'nosniff',
            'Referrer-Policy'        => 'strict-origin-when-cross-origin',
        ];

        $hsts = $this->hstsValue();
        if ($hsts !== null) {
            $securityHeaders['Strict-Transport-Security'] = $hsts;
        }

        foreach ($securityHeaders as $key => $value) {
            if (!isset($this->headers[$key])) {
                header("$key: $value");
            }
        }

        foreach ($this->headers as $key => $value) {
            header("$key: $value");
        }

        if ($this->stream !== null) {
            // A long transfer must not block other requests of the same user.
            Session::close();

            while (ob_get_level() > 0) {
                ob_end_clean();
            }

            ($this->stream)();
            exit;
        }

        echo $this->body;
        exit;
    }

    /**
     * Sent only over HTTPS. Without includeSubDomains by default, because this
     * would also affect subdomains the application does not control.
     * APP_HSTS in .env overrides the value; APP_HSTS=off disables the header.
     */
    private function hstsValue(): ?string
    {
        if (!Request::isSecure()) {
            return null;
        }

        $value = defined('APP_HSTS') ? trim((string) constant('APP_HSTS')) : 'max-age=31536000';

        return $value === '' || strtolower($value) === 'off' ? null : $value;
    }

    private function isInternalUrl(string $url): bool
    {
        // Browsers ignore control characters and treat a backslash as a slash.
        if ($url === '' || $url !== trim($url) || preg_match('/[\x00-\x1F\x7F]/', $url)) {
            return false;
        }

        $normalized = str_replace('\\', '/', $url);

        if (str_starts_with($normalized, '//')) {
            return false;
        }

        if (!preg_match('/^[a-z][a-z0-9+.-]*:/i', $normalized)) {
            return true; // Relative URL
        }

        $target = parse_url($normalized);
        $scheme = strtolower((string) ($target['scheme'] ?? ''));

        if (!in_array($scheme, ['http', 'https'], true) || isset($target['user']) || !isset($target['host'])) {
            return false;
        }

        $current = parse_url('//' . ($_SERVER['HTTP_HOST'] ?? ''));
        if (!is_array($current) || !isset($current['host'])) {
            return false;
        }

        // A missing port means the default port of the target scheme,
        // so that http://example.com can redirect to https://example.com.
        $defaultPort = $scheme === 'https' ? 443 : 80;

        return strtolower($target['host']) === strtolower($current['host'])
            && ($target['port'] ?? $defaultPort) === ($current['port'] ?? $defaultPort);
    }

    private function contentDisposition(string $name, bool $inline): string
    {
        $name = str_replace(['/', '\\'], '_', $name);
        $name = (string) preg_replace('/[\x00-\x1F\x7F]/', '', $name);

        $fallback = (string) preg_replace('/[^\x20-\x7E]/', '_', $name);
        $fallback = str_replace(['"', '%', ';'], '_', $fallback);

        return sprintf(
            '%s; filename="%s"; filename*=UTF-8\'\'%s',
            $inline ? 'inline' : 'attachment',
            $fallback,
            rawurlencode($name)
        );
    }
}
