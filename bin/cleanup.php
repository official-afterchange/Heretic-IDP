<?php

declare(strict_types=1);

// Deletes expired tokens and join records. Run periodically (cron / scheduled task).

use Heretic\Idp\Config;
use Heretic\Idp\Repository\EmailTokenRepository;
use Heretic\Idp\Repository\JoinRepository;
use Heretic\Idp\Repository\LauncherCodeRepository;
use Heretic\Idp\Repository\LoginFailureRepository;
use Heretic\Idp\Repository\RateLimitHitRepository;
use Heretic\Idp\Repository\TokenRepository;
use Heretic\Idp\Service\RateLimiter;

$container = require dirname(__DIR__) . '/config/bootstrap.php';
$config = $container->get(Config::class);

$tokens = $container->get(TokenRepository::class)
    ->deleteIssuedBefore(time() - $config->tokenRefreshableSeconds);
$joins = $container->get(JoinRepository::class)
    ->deleteOlderThan($config->joinTtlSeconds);
$failures = $container->get(LoginFailureRepository::class)
    ->deleteOlderThan(time() - $config->rateLimitWindowSeconds);

$launcherCodes = $container->get(LauncherCodeRepository::class)->deleteExpired();

$hits = $container->get(RateLimitHitRepository::class)
    ->deleteOlderThan(time() - $config->registerLimitWindowSeconds);

echo "Deleted $tokens expired tokens, $joins stale joins, $failures old login failures,"
    . " $launcherCodes expired launcher codes and $hits old rate-limit hits.\n";
