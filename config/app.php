<?php

declare(strict_types=1);

use Heretic\Idp\Config;
use Heretic\Idp\Http\AuthlibInjectorHeaderMiddleware;
use Heretic\Idp\Http\ErrorHandler;
use Psr\Container\ContainerInterface;
use Slim\App;
use Slim\Factory\AppFactory;

/** @var ContainerInterface $container */
$container = require __DIR__ . '/bootstrap.php';

AppFactory::setContainer($container);
$app = AppFactory::create();

$app->addBodyParsingMiddleware();
$app->addRoutingMiddleware();

$config = $container->get(Config::class);
$errorMiddleware = $app->addErrorMiddleware($config->debug, true, true);
$errorMiddleware->setDefaultErrorHandler(new ErrorHandler($app->getResponseFactory()));

// Added last so it wraps error responses too.
$app->add(AuthlibInjectorHeaderMiddleware::class);

(require __DIR__ . '/routes.php')($app);

return $app;
