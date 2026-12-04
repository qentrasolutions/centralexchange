<?php

declare(strict_types=1);

namespace Cenx\Http;

/**
 * Minimaler Router: exakte Pfade je HTTP-Methode.
 * Platzhalter wie /extensions/{id} kommen dazu, sobald die ersten
 * Verwaltungsseiten sie brauchen.
 */
final class Router
{
    /** @var array<string, array<string, callable(Request): Response>> */
    private array $routes = [];

    /** @var array<string, callable(Request): Response> Pfadpräfix => Handler (nur GET) */
    private array $prefixes = [];

    /** @var array<string, callable(Request): Response> Pfadpräfix => Handler (alle Methoden, z. B. WebDAV) */
    private array $anyPrefixes = [];

    /**
     * Alle GET-Anfragen unterhalb eines Pfads, z. B. Dateien der Provisionierung.
     *
     * @param callable(Request): Response $handler
     */
    public function prefix(string $prefix, callable $handler): void
    {
        $this->prefixes[rtrim($prefix, '/') . '/'] = $handler;
    }

    /**
     * Alle Anfragen jeder Methode auf einen Pfad und darunter (CardDAV:
     * PROPFIND, REPORT, OPTIONS …). Der Handler prüft die Methode selbst.
     *
     * @param callable(Request): Response $handler
     */
    public function tree(string $prefix, callable $handler): void
    {
        $this->anyPrefixes[rtrim($prefix, '/')] = $handler;
    }

    /**
     * @param callable(Request): Response $handler
     */
    public function get(string $path, callable $handler): void
    {
        $this->add('GET', $path, $handler);
    }

    /**
     * @param callable(Request): Response $handler
     */
    public function post(string $path, callable $handler): void
    {
        $this->add('POST', $path, $handler);
    }

    /**
     * @param callable(Request): Response $handler
     */
    public function add(string $method, string $path, callable $handler): void
    {
        $this->routes[Request::normalizePath($path)][strtoupper($method)] = $handler;
    }

    public function dispatch(Request $request): Response
    {
        foreach ($this->anyPrefixes as $prefix => $handler) {
            if ($request->path === $prefix || str_starts_with($request->path, $prefix . '/')) {
                return $handler($request);
            }
        }
        $byMethod = $this->routes[$request->path] ?? null;
        if ($byMethod === null && in_array($request->method, ['GET', 'HEAD'], true)) {
            foreach ($this->prefixes as $prefix => $handler) {
                if (str_starts_with($request->path, $prefix)) {
                    return $handler($request);
                }
            }
        }
        if ($byMethod === null) {
            return new Response('Seite nicht gefunden', 404, ['Content-Type' => 'text/plain; charset=utf-8']);
        }

        $method = $request->method === 'HEAD' ? 'GET' : $request->method;
        $handler = $byMethod[$method] ?? null;
        if ($handler === null) {
            return new Response('Methode nicht erlaubt', 405, [
                'Content-Type' => 'text/plain; charset=utf-8',
                'Allow' => implode(', ', array_keys($byMethod)),
            ]);
        }

        return $handler($request);
    }
}
