<?php

declare(strict_types=1);

namespace Tx9\Http;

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
        private readonly ?string $body = null,
    ) {
    }

    /**
     * Roher Inhalt der Anfrage (z. B. XML bei CardDAV), höchstens 1 MiB.
     */
    public function body(): string
    {
        if ($this->body !== null) {
            return $this->body;
        }
        $raw = PHP_SAPI === 'cli' ? false : file_get_contents('php://input', false, null, 0, 1048576);

        return $raw === false ? '' : $raw;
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
     * Formularfeld mit mehreren Werten (name[] oder name[key]), nur Zeichenketten.
     *
     * @return array<int|string, string>
     */
    public function inputArray(string $key): array
    {
        $value = $this->post[$key] ?? [];
        if (!is_array($value)) {
            return [];
        }

        return array_map('strval', array_filter($value, 'is_scalar'));
    }

    /**
     * Liste gleichartiger Formularzeilen, z. B. links[0][label], links[0][url].
     *
     * @return list<array<string, string>>
     */
    public function inputRows(string $key): array
    {
        $value = $this->post[$key] ?? [];
        if (!is_array($value)) {
            return [];
        }
        $rows = [];
        foreach ($value as $row) {
            if (is_array($row)) {
                $rows[] = array_map('strval', array_filter($row, 'is_scalar'));
            }
        }

        return $rows;
    }

    /**
     * Zugangsdaten aus HTTP Basic Auth (Provisionierung der Telefone).
     *
     * @return array{0: string, 1: string}|null
     */
    public function basicAuth(): ?array
    {
        if (isset($this->server['PHP_AUTH_USER'])) {
            return [$this->server['PHP_AUTH_USER'], $this->server['PHP_AUTH_PW'] ?? ''];
        }
        $header = $this->server['HTTP_AUTHORIZATION'] ?? $this->server['REDIRECT_HTTP_AUTHORIZATION'] ?? '';
        if (!str_starts_with($header, 'Basic ')) {
            return null;
        }
        $decoded = base64_decode(substr($header, 6), true);
        if ($decoded === false || !str_contains($decoded, ':')) {
            return null;
        }
        [$user, $password] = explode(':', $decoded, 2);

        return [$user, $password];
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

    /** Rohwert aus $_SERVER, z. B. PHP_AUTH_DIGEST */
    public function server(string $key): ?string
    {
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
