<?php

declare(strict_types=1);

// Generates the RSA-4096 key used to sign texture properties.
// Usage: php bin/generate-keys.php [--force | --if-missing]

use Heretic\Idp\Config;

$container = require dirname(__DIR__) . '/config/bootstrap.php';
$path = $container->get(Config::class)->signingKeyPath;

if (is_file($path) && in_array('--if-missing', $argv, true)) {
    echo "Signing key already present at $path\n";
    exit(0);
}

if (is_file($path) && !in_array('--force', $argv, true)) {
    fwrite(STDERR, "Key already exists at $path (use --force to overwrite; this breaks existing signatures).\n");
    exit(1);
}

$key = openssl_pkey_new(['private_key_bits' => 4096, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
if ($key === false || !openssl_pkey_export($key, $pem)) {
    fwrite(STDERR, 'Key generation failed: ' . openssl_error_string() . "\n");
    exit(1);
}

if (!is_dir(dirname($path))) {
    mkdir(dirname($path), 0700, true);
}
file_put_contents($path, $pem);
@chmod($path, 0600);

echo "Signing key written to $path\n";
