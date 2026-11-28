<?php

declare(strict_types=1);

namespace Heretic\Idp\Service;

use Heretic\Idp\Config;

/**
 * Builds the Yggdrasil profile representations.
 */
final readonly class ProfileSerializer
{
    public function __construct(
        private Config $config,
        private SignatureService $signatures,
    ) {
    }

    /**
     * Minimal form used in authserver responses and name lookups.
     *
     * @param array{id: string, name: string} $profile
     * @return array{id: string, name: string}
     */
    public function brief(array $profile): array
    {
        return ['id' => $profile['id'], 'name' => $profile['name']];
    }

    /**
     * Full form with the base64 "textures" property, optionally signed.
     *
     * @param array{id: string, name: string, skin_hash: ?string, skin_model: string, cape_hash: ?string} $profile
     * @return array{id: string, name: string, properties: list<array{name: string, value: string, signature?: string}>}
     */
    public function full(array $profile, bool $signed): array
    {
        $textures = [];
        if ($profile['skin_hash'] !== null) {
            $textures['SKIN'] = ['url' => $this->textureUrl($profile['skin_hash'])];
            if ($profile['skin_model'] === 'slim') {
                $textures['SKIN']['metadata'] = ['model' => 'slim'];
            }
        }
        if ($profile['cape_hash'] !== null) {
            $textures['CAPE'] = ['url' => $this->textureUrl($profile['cape_hash'])];
        }

        $value = base64_encode(json_encode([
            'timestamp' => (int) (microtime(true) * 1000),
            'profileId' => $profile['id'],
            'profileName' => $profile['name'],
            'textures' => (object) $textures,
        ], JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));

        $property = ['name' => 'textures', 'value' => $value];
        if ($signed) {
            $property['signature'] = $this->signatures->sign($value);
        }

        return [
            'id' => $profile['id'],
            'name' => $profile['name'],
            'properties' => [$property],
        ];
    }

    private function textureUrl(string $hash): string
    {
        return $this->config->texturesBaseUrl . '/textures/' . $hash;
    }
}
