<?php

declare(strict_types=1);

use DI\ContainerBuilder;
use Dotenv\Dotenv;
use Heretic\Idp\Config;
use Psr\Container\ContainerInterface;

$rootDir = dirname(__DIR__);

require $rootDir . '/vendor/autoload.php';

Dotenv::createImmutable($rootDir)->safeLoad();

$builder = new ContainerBuilder();
$builder->useAutowiring(true);
$builder->addDefinitions([
    // Real environment variables (getenv) plus values loaded from .env ($_ENV).
    // $_ENV alone is not enough: PHP's default variables_order ("GPCS") leaves it empty.
    Config::class => static fn (): Config => Config::fromEnv(array_merge(getenv(), $_ENV), $rootDir),

    PDO::class => static function (ContainerInterface $c): PDO {
        $config = $c->get(Config::class);
        $dsn = sprintf(
            'mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4',
            $config->dbHost,
            $config->dbPort,
            $config->dbName,
        );

        return new PDO($dsn, $config->dbUser, $config->dbPass, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
    },
]);

return $builder->build();
