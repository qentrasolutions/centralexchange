<?php

declare(strict_types=1);

namespace CentralExchange\Http;

/**
 * Minimaler Router: exakte Pfade je HTTP-Methode.
 * Platzhalter wie /extensions/{id} kommen dazu, sobald die ersten
 * Verwaltungsseiten sie brauchen.
 */
final class Router
{
    /** @var array<string, array<string, callable(Request): Response>> */
    private array $routes = [];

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
        $byMethod = $this->routes[$request->path] ?? null;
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
