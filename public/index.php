<?php

declare(strict_types=1);

use CentralExchange\Asterisk\AsteriskFactory;
use CentralExchange\Database\ConnectionFactory;
use CentralExchange\Http\NativeSession;
use CentralExchange\Http\Request;
use CentralExchange\Kernel;

// Eingebauter PHP-Entwicklungsserver: vorhandene Dateien (CSS, JS) direkt ausliefern.
if (PHP_SAPI === 'cli-server' && is_file(__DIR__ . (string) parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH))) {
    return false;
}

$root = dirname(__DIR__);
require $root . '/vendor/autoload.php';

$configFile = $root . '/config/config.php';
if (!is_file($configFile)) {
    http_response_code(503);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'CentralExchange ist noch nicht eingerichtet: config/config.php fehlt (siehe README).';
    exit;
}

/** @var array<string, mixed> $config */
$config = require $configFile;
$request = Request::fromGlobals();

$kernel = new Kernel(
    $config,
    ConnectionFactory::create($config['database']),
    new NativeSession($request->isHttps() || !empty($config['force_secure_cookie'])),
    AsteriskFactory::engine($config),
);
$kernel->handle($request)->send();
