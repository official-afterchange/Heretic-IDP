<?php

declare(strict_types=1);

namespace Heretic\Idp\Service;

use Heretic\Idp\Config;
use OpenSSLAsymmetricKey;
use RuntimeException;

/**
 * Signs profile properties with SHA1withRSA, as expected by authlib.
 */
final class SignatureService
{
    private ?OpenSSLAsymmetricKey $privateKey = null;

    public function __construct(private readonly Config $config)
    {
    }

    public function sign(string $data): string
    {
        if (!openssl_sign($data, $signature, $this->privateKey(), OPENSSL_ALGO_SHA1)) {
            throw new RuntimeException('Failed to sign data: ' . openssl_error_string());
        }

        return base64_encode($signature);
    }

    /**
     * RS256 (SHA256withRSA) signature for the website's JWT. Same key as the Yggdrasil signatures, never the
     * same algorithm: a SHA-1 texture signature never verifies as SHA-256, and the other way round.
     */
    public function signRs256(string $data): string
    {
        if (!openssl_sign($data, $signature, $this->privateKey(), OPENSSL_ALGO_SHA256)) {
            throw new RuntimeException('Failed to sign data: ' . openssl_error_string());
        }

        return $signature;
    }

    /**
     * Modulus and exponent of the public key, as big-endian bytes.
     *
     * @return array{n: string, e: string}
     */
    public function publicKeyRsa(): array
    {
        $details = openssl_pkey_get_details($this->privateKey());
        if ($details === false || !isset($details['rsa']['n'], $details['rsa']['e'])) {
            throw new RuntimeException('The signing key is not an RSA key.');
        }

        return ['n' => $details['rsa']['n'], 'e' => $details['rsa']['e']];
    }

    public function publicKeyPem(): string
    {
        $details = openssl_pkey_get_details($this->privateKey());
        if ($details === false) {
            throw new RuntimeException('Unable to read signing key details.');
        }

        return $details['key'];
    }

    /**
     * Public key as raw X.509 SubjectPublicKeyInfo DER (the form /publickeys publishes).
     */
    public function publicKeyDer(): string
    {
        return Pem::toDer($this->publicKeyPem());
    }

    private function privateKey(): OpenSSLAsymmetricKey
    {
        if ($this->privateKey !== null) {
            return $this->privateKey;
        }

        $path = $this->config->signingKeyPath;
        if (!is_file($path)) {
            throw new RuntimeException(sprintf('Signing key not found at %s. Run `composer keys`.', $path));
        }

        $key = openssl_pkey_get_private((string) file_get_contents($path));
        if ($key === false) {
            throw new RuntimeException('Invalid signing key: ' . openssl_error_string());
        }

        return $this->privateKey = $key;
    }
}
