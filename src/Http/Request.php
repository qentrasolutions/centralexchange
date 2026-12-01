<?php

declare(strict_types=1);

namespace Cenx\Http;

/**
 * Unveränderliche Sicht auf die eingehende HTTP-Anfrage.
 */
final class Request
{
    /**
     * @param array<string, mixed>  $query
     * @param array<string, mixed>  $post
     * @param array<string, string> $server
     * @param array<string, mixed>  $files wie $_FILES
     * @param array<string, mixed>  $cookies
     */
    public function __construct(
        public readonly string $method,
        public readonly string $path,
        private readonly array $query = [],
        private readonly array $post = [],
        private readonly array $server = [],
        private readonly array $files = [],
        private readonly array $cookies = [],
    ) {
    }

    public static function fromGlobals(): self
    {
        $uri = (string) ($_SERVER['REQUEST_URI'] ?? '/');
        $path = (string) (parse_url($uri, PHP_URL_PATH) ?? '/');

        return new self(
            strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')),
            self::normalizePath($path),
            $_GET,
            $_POST,
            array_map('strval', array_filter($_SERVER, 'is_scalar')),
            $_FILES,
            $_COOKIE,
        );
    }

    public static function normalizePath(string $path): string
    {
        $path = '/' . trim($path, '/');

        return $path === '' ? '/' : $path;
    }

    public function query(string $key, string $default = ''): string
    {
        $value = $this->query[$key] ?? $default;

        return is_string($value) ? $value : $default;
    }

    public function input(string $key, string $default = ''): string
    {
        $value = $this->post[$key] ?? $default;

        return is_string($value) ? $value : $default;
    }

    /**
     * Hochgeladene Datei (einzelnes Feld, kein Array).
     *
     * @return array{name: string, tmp_name: string, size: int, error: int}|null
     */
    public function file(string $key): ?array
    {
        $file = $this->files[$key] ?? null;
        if (!is_array($file) || !is_string($file['tmp_name'] ?? null) || !is_int($file['error'] ?? null)) {
            return null;
        }

        return [
            'name' => (string) ($file['name'] ?? ''),
            'tmp_name' => $file['tmp_name'],
            'size' => (int) ($file['size'] ?? 0),
            'error' => $file['error'],
        ];
    }

    public function cookie(string $name): ?string
    {
        $value = $this->cookies[$name] ?? null;

        return is_string($value) ? $value : null;
    }

    public function header(string $name): ?string
    {
        $key = 'HTTP_' . strtoupper(str_replace('-', '_', $name));

        return $this->server[$key] ?? null;
    }

    public function clientIp(): string
    {
        // Bewusst nur REMOTE_ADDR: X-Forwarded-For ist fälschbar und wird erst
        // ausgewertet, wenn ein vertrauenswürdiger Reverse-Proxy konfiguriert ist.
        return $this->server['REMOTE_ADDR'] ?? '0.0.0.0';
    }

    public function isHttps(): bool
    {
        $https = strtolower($this->server['HTTPS'] ?? '');

        return $https !== '' && $https !== 'off';
    }

    public function wantsJson(): bool
    {
        return str_contains($this->header('Accept') ?? '', 'application/json');
    }
}
