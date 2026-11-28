<?php

declare(strict_types=1);

namespace Heretic\Idp\Service;

use Heretic\Idp\Config;
use Heretic\Idp\Repository\LoginFailureRepository;
use Heretic\Idp\Yggdrasil\YggdrasilException;

/**
 * Sliding-window limit on failed logins, per account login and per client IP.
 * Buckets are SHA-256 hashes so no raw login or IP is stored.
 */
final readonly class LoginRateLimiter
{
    public function __construct(
        private Config $config,
        private LoginFailureRepository $failures,
    ) {
    }

    public function assertAllowed(string $login, ?string $ip): void
    {
        $since = time() - $this->config->rateLimitWindowSeconds;

        if ($this->failures->countSince(self::loginBucket($login), $since) >= $this->config->rateLimitPerLogin) {
            throw YggdrasilException::tooManyAttempts();
        }
        if ($ip !== null && $this->failures->countSince(self::ipBucket($ip), $since) >= $this->config->rateLimitPerIp) {
            throw YggdrasilException::tooManyAttempts();
        }
    }

    public function recordFailure(string $login, ?string $ip): void
    {
        $this->failures->record(self::loginBucket($login));
        if ($ip !== null) {
            $this->failures->record(self::ipBucket($ip));
        }
    }

    public function clearLogin(string $login): void
    {
        $this->failures->clear(self::loginBucket($login));
    }

    private static function loginBucket(string $login): string
    {
        return hash('sha256', 'login:' . strtolower($login));
    }

    private static function ipBucket(string $ip): string
    {
        return hash('sha256', 'ip:' . $ip);
    }
}
