<?php

declare(strict_types=1);

namespace Heretic\Idp\Service;

use Heretic\Idp\Repository\RateLimitHitRepository;
use Heretic\Idp\Yggdrasil\YggdrasilException;

/**
 * Sliding-window limiter for actions other than failed logins (see LoginRateLimiter).
 * Every call counts, successful or not. Keys are hashed before storage.
 */
final readonly class RateLimiter
{
    /** Longest window any caller may use; bin/cleanup.php purges hits older than this. */
    public const int MAX_WINDOW_SECONDS = 86400;

    public function __construct(private RateLimitHitRepository $hits)
    {
    }

    public function hit(string $action, string $key, int $limit, int $windowSeconds): void
    {
        $bucket = hash('sha256', $action . ':' . strtolower($key));
        $windowSeconds = min($windowSeconds, self::MAX_WINDOW_SECONDS);

        if ($this->hits->countSince($bucket, time() - $windowSeconds) >= $limit) {
            throw new YggdrasilException(429, 'TooManyRequests', 'Too many requests, try again later.');
        }
        $this->hits->record($bucket);
    }
}
