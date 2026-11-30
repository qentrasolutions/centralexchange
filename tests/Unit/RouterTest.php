<?php

declare(strict_types=1);

namespace CentralExchange\Tests\Unit;

use CentralExchange\Http\Request;
use CentralExchange\Http\Response;
use CentralExchange\Http\Router;
use PHPUnit\Framework\TestCase;

final class RouterTest extends TestCase
{
    public function testDispatchesByMethodAndPath(): void
    {
        $router = new Router();
        $router->get('/a', static fn (): Response => new Response('get-a'));
        $router->post('/a', static fn (): Response => new Response('post-a'));

        self::assertSame('get-a', $router->dispatch(new Request('GET', '/a'))->body);
        self::assertSame('post-a', $router->dispatch(new Request('POST', '/a'))->body);
        self::assertSame('get-a', $router->dispatch(new Request('HEAD', '/a'))->body);
    }

    public function testUnknownPathIs404AndWrongMethodIs405(): void
    {
        $router = new Router();
        $router->get('/a', static fn (): Response => new Response('a'));

        self::assertSame(404, $router->dispatch(new Request('GET', '/b'))->status);
        $response = $router->dispatch(new Request('DELETE', '/a'));
        self::assertSame(405, $response->status);
        self::assertSame('GET', $response->header('Allow'));
    }

    public function testNormalizesTrailingSlashes(): void
    {
        self::assertSame('/', Request::normalizePath(''));
        self::assertSame('/', Request::normalizePath('/'));
        self::assertSame('/trunks', Request::normalizePath('/trunks/'));
    }
}
