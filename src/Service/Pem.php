<?php

declare(strict_types=1);

namespace Heretic\Idp\Service;

use RuntimeException;

final class Pem
{
    public static function toDer(string $pem): string
    {
        $body = preg_replace('/-----(BEGIN|END) [A-Z ]+-----|\s+/', '', $pem);
        $der = base64_decode((string) $body, true);
        if ($der === false || $der === '') {
            throw new RuntimeException('Invalid PEM data.');
        }

        return $der;
    }

    /**
     * Wraps DER bytes with the given label, 64 chars per line.
     */
    public static function fromDer(string $der, string $label): string
    {
        return "-----BEGIN {$label}-----\n"
            . chunk_split(base64_encode($der), 64, "\n")
            . "-----END {$label}-----\n";
    }
}
