<?php

declare(strict_types=1);

namespace Heretic\Idp;

final readonly class Config
{
    public const string IMPLEMENTATION_NAME = 'Heretic IDP';
    public const string VERSION = '0.1.0';
    /** Root of the Yggdrasil API (authlib-injector): / is the players' home page. */
    public const string YGGDRASIL_ROOT = '/api/yggdrasil';

    /**
     * @param list<string> $skinDomains
     */
    public function __construct(
        public bool $debug,
        public string $appUrl,
        public string $serverName,
        public string $dbHost,
        public int $dbPort,
        public string $dbName,
        public string $dbUser,
        public string $dbPass,
        public string $signingKeyPath,
        public string $texturesBaseUrl,
        public string $texturesPath,
        public array $skinDomains,
        public int $tokenValidSeconds,
        public int $tokenRefreshableSeconds,
        public int $maxTokensPerUser,
        public int $joinTtlSeconds,
        public bool $trustProxy,
        public int $rateLimitWindowSeconds,
        public int $rateLimitPerLogin,
        public int $rateLimitPerIp,
        public bool $registrationEnabled,
        public int $registerLimitWindowSeconds,
        public int $registerLimitPerIp,
        public int $maxProfilesPerUser,
        public int $nameChangeCooldownDays,
        public int $nameReservationDays,
        public string $mailerDsn,
        public string $mailFrom,
        public bool $requireEmailVerification,
        public string $siteName,
        public string $serverAddress,
        public string $discordServerId,
    ) {
    }

    /**
     * @param array<string, mixed> $env
     */
    public static function fromEnv(array $env, string $rootDir): self
    {
        // An empty value counts as unset: hosts like Pterodactyl pass every variable, even blank ones.
        $get = static fn (string $key, string $default = ''): string
            => ($value = (string) ($env[$key] ?? '')) === '' ? $default : $value;
        $bool = static fn (string $key, bool $default = false): bool
            => ($value = (string) ($env[$key] ?? '')) === '' ? $default : filter_var($value, FILTER_VALIDATE_BOOL);
        $path = static fn (string $p): string
            => preg_match('#^([A-Za-z]:[\\\\/]|/)#', $p) === 1 ? $p : $rootDir . '/' . $p;

        $appUrl = rtrim($get('APP_URL', 'http://localhost:8080'), '/');
        $texturesBaseUrl = rtrim($get('TEXTURES_BASE_URL', $appUrl), '/');

        $skinDomains = array_filter(array_map('trim', explode(',', $get('SKIN_DOMAINS'))));
        $textureHost = parse_url($texturesBaseUrl, PHP_URL_HOST);
        if (is_string($textureHost)) {
            $skinDomains[] = $textureHost;
        }

        return new self(
            debug: $bool('APP_DEBUG'),
            appUrl: $appUrl,
            serverName: $get('SERVER_NAME', 'Heretic IDP'),
            dbHost: $get('DB_HOST', '127.0.0.1'),
            dbPort: (int) $get('DB_PORT', '3306'),
            dbName: $get('DB_NAME', 'heretic_idp'),
            dbUser: $get('DB_USER', 'heretic'),
            dbPass: $get('DB_PASS'),
            signingKeyPath: $path($get('SIGNING_KEY_PATH', 'storage/keys/signing.pem')),
            texturesBaseUrl: $texturesBaseUrl,
            texturesPath: $path($get('TEXTURES_PATH', 'storage/textures')),
            skinDomains: array_values(array_unique($skinDomains)),
            tokenValidSeconds: (int) $get('TOKEN_VALID_SECONDS', '432000'),
            tokenRefreshableSeconds: (int) $get('TOKEN_REFRESHABLE_SECONDS', '2592000'),
            maxTokensPerUser: max(1, (int) $get('MAX_TOKENS_PER_USER', '10')),
            joinTtlSeconds: (int) $get('JOIN_TTL_SECONDS', '30'),
            trustProxy: $bool('TRUST_PROXY'),
            rateLimitWindowSeconds: max(1, (int) $get('RATE_LIMIT_WINDOW_SECONDS', '300')),
            rateLimitPerLogin: max(1, (int) $get('RATE_LIMIT_PER_LOGIN', '5')),
            rateLimitPerIp: max(1, (int) $get('RATE_LIMIT_PER_IP', '20')),
            registrationEnabled: $bool('REGISTRATION_ENABLED', true),
            registerLimitWindowSeconds: max(1, (int) $get('REGISTER_LIMIT_WINDOW_SECONDS', '3600')),
            registerLimitPerIp: max(1, (int) $get('REGISTER_LIMIT_PER_IP', '3')),
            maxProfilesPerUser: max(1, (int) $get('MAX_PROFILES_PER_USER', '3')),
            nameChangeCooldownDays: max(0, (int) $get('NAME_CHANGE_COOLDOWN_DAYS', '30')),
            nameReservationDays: max(0, (int) $get('NAME_RESERVATION_DAYS', '37')),
            // null://null discards mails: set a real DSN (smtp://user:pass@host:port) in production.
            mailerDsn: $get('MAILER_DSN', 'null://null'),
            mailFrom: $get('MAIL_FROM', 'Heretic IDP <no-reply@localhost>'),
            requireEmailVerification: $bool('REQUIRE_EMAIL_VERIFICATION'),
            // What players see on the website and in emails; SERVER_NAME is the launcher's metadata.
            siteName: $get('SITE_NAME', 'Heretic'),
            serverAddress: $get('SERVER_ADDRESS'),
            // Discord server shown on the home page (its widget must be enabled in the server settings).
            discordServerId: preg_match('/^\d{1,20}$/', $get('DISCORD_SERVER_ID')) === 1 ? $get('DISCORD_SERVER_ID') : '',
        );
    }
}
