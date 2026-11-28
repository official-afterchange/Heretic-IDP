<?php

declare(strict_types=1);

namespace Heretic\Idp\Service;

use RuntimeException;

/**
 * Issues player chat-signing key pairs (POST /minecraftservices/player/certificates), as used by
 * Minecraft 1.19+. Stateless: a fresh pair is generated per call; the client caches it until
 * refreshedAfter, and servers only check our signature over it.
 */
final readonly class PlayerCertificateService
{
    public const int EXPIRES_AFTER_SECONDS = 48 * 3600;
    public const int REFRESH_AFTER_SECONDS = 36 * 3600;

    public function __construct(private SignatureService $signatures)
    {
    }

    /**
     * @return array{
     *     keyPair: array{privateKey: string, publicKey: string},
     *     publicKeySignature: string,
     *     publicKeySignatureV2: string,
     *     expiresAt: string,
     *     refreshedAfter: string
     * }
     */
    public function issue(string $profileId): array
    {
        $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        if ($key === false || !openssl_pkey_export($key, $privatePem)) {
            throw new RuntimeException('Player key generation failed: ' . openssl_error_string());
        }
        $details = openssl_pkey_get_details($key);
        if ($details === false) {
            throw new RuntimeException('Unable to read player key.');
        }

        $privateDer = Pem::toDer($privatePem);   // PKCS#8
        $publicDer = Pem::toDer($details['key']); // X.509 SubjectPublicKeyInfo

        $nowMs = (int) (microtime(true) * 1000);
        $expiresMs = $nowMs + self::EXPIRES_AFTER_SECONDS * 1000;

        return [
            'keyPair' => [
                // Mojang labels these "RSA" although the content is PKCS#8 / X.509; the client
                // strips exactly these labels before decoding.
                'privateKey' => Pem::fromDer($privateDer, 'RSA PRIVATE KEY'),
                'publicKey' => Pem::fromDer($publicDer, 'RSA PUBLIC KEY'),
            ],
            'publicKeySignature' => $this->signatures->sign(self::v1Payload($expiresMs, $publicDer)),
            'publicKeySignatureV2' => $this->signatures->sign(self::v2Payload($profileId, $expiresMs, $publicDer)),
            'expiresAt' => self::isoMillis($expiresMs),
            'refreshedAfter' => self::isoMillis($nowMs + self::REFRESH_AFTER_SECONDS * 1000),
        ];
    }

    /**
     * 1.19.1+: profile UUID (16 bytes) + expiresAt epoch millis (int64 BE) + public key DER.
     */
    public static function v2Payload(string $profileId, int $expiresMs, string $publicDer): string
    {
        return hex2bin($profileId) . pack('J', $expiresMs) . $publicDer;
    }

    /**
     * 1.19.0 only: expiresAt millis as text + the key in Java's MIME base64 PEM form.
     */
    public static function v1Payload(int $expiresMs, string $publicDer): string
    {
        $mime = rtrim(chunk_split(base64_encode($publicDer), 76, "\r\n"), "\r\n");

        return $expiresMs . "-----BEGIN RSA PUBLIC KEY-----\n" . $mime . "\n-----END RSA PUBLIC KEY-----\n";
    }

    public static function isoMillis(int $ms): string
    {
        return gmdate('Y-m-d\TH:i:s', intdiv($ms, 1000)) . sprintf('.%03dZ', $ms % 1000);
    }
}
