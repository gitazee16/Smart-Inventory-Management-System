<?php

declare(strict_types=1);

/**
 * SMARTA — Front Controller
 * Semua request HTTP masuk melalui file ini (document root = folder public/).
 */

require dirname(__DIR__) . '/app/bootstrap.php';

use App\Core\Request;
use App\Core\Router;

$router = new Router();

/** @var callable(Router):void $routes */
$routes = require SMARTA_BASE . '/routes/web.php';
$routes($router);

$request = new Request();
$router->dispatch($request);
