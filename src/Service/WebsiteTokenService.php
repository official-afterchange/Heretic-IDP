<?php

declare(strict_types=1);

namespace Heretic\Idp\Service;

use Heretic\Idp\Config;

/**
 * Signed player card for the website (WEBSITE_URL): a JWT (RS256) saying which player is on this browser,
 * with their pseudo and skin, so the website can show them. Public data only: it grants no access to anything.
 * The website checks it against the keys published at /.well-known/jwks.json.
 */
final readonly class WebsiteTokenService
{
    public const int LIFETIME = 30 * 86400;

    public function __construct(
        private Config $config,
        private SignatureService $signatures,
    ) {
    }

    /**
     * The profile the website shows: the first one with a skin, else the first one.
     *
     * @template T of array{skin_hash: ?string}
     * @param list<T> $profiles
     * @return T|null
     */
    public static function pick(array $profiles): ?array
    {
        foreach ($profiles as $profile) {
            if ($profile['skin_hash'] !== null) {
                return $profile;
            }
        }

        return $profiles[0] ?? null;
    }

    /**
     * @param array{id: string, name: string, skin_hash: ?string, skin_model: string} $profile
     */
    public function issue(array $profile, ?int $now = null): string
    {
        $now ??= time();

        return $this->encode([
            'iss' => $this->config->appUrl,
            'aud' => $this->config->websiteUrl,
            'sub' => $profile['id'],
            'name' => $profile['name'],
            'skin' => $profile['skin_hash'] === null ? null : $this->config->texturesBaseUrl . '/textures/' . $profile['skin_hash'],
            'slim' => $profile['skin_model'] === 'slim',
            'iat' => $now,
            'exp' => $now + self::LIFETIME,
        ]);
    }

    /**
     * @param array<string, mixed> $claims
     */
    public function encode(array $claims): string
    {
        $header = ['alg' => 'RS256', 'typ' => 'JWT', 'kid' => $this->keyId()];
        $input = self::b64(self::json($header)) . '.' . self::b64(self::json($claims));

        return $input . '.' . self::b64($this->signatures->signRs256($input));
    }

    /**
     * The public key as a JSON Web Key Set.
     *
     * @return array{keys: list<array<string, string>>}
     */
    public function jwks(): array
    {
        $rsa = $this->signatures->publicKeyRsa();

        return ['keys' => [[
            'kty' => 'RSA',
            'use' => 'sig',
            'alg' => 'RS256',
            'kid' => $this->keyId(),
            'n' => self::b64($rsa['n']),
            'e' => self::b64($rsa['e']),
        ]]];
    }

    private function keyId(): string
    {
        return substr(self::b64(hash('sha256', $this->signatures->publicKeyDer(), true)), 0, 16);
    }

    /**
     * @param array<string, mixed> $data
     */
    private static function json(array $data): string
    {
        return json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    }

    public static function b64(string $bytes): string
    {
        return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
    }
}
