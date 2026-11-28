<?php

declare(strict_types=1);

// Creates an account and its player profile from the command line (bypasses REGISTRATION_ENABLED
// and the per-IP limit, same validation as POST /api/account/register).
// Usage: php bin/create-user.php <email> <playerName>
// The password is read from STDIN (one line), e.g.:  echo "secret" | php bin/create-user.php a@b.c Steve

use Heretic\Idp\Service\AccountService;
use Heretic\Idp\Yggdrasil\YggdrasilException;

$container = require dirname(__DIR__) . '/config/bootstrap.php';

[, $email, $name] = $argv + [null, null, null];

if (!is_string($email) || !is_string($name)) {
    fwrite(STDERR, "Usage: php bin/create-user.php <email> <playerName>\n");
    exit(1);
}

fwrite(STDERR, 'Password: ');
$password = rtrim((string) fgets(STDIN), "\r\n");

try {
    $ids = $container->get(AccountService::class)->register($email, $password, $name);
} catch (YggdrasilException $e) {
    fwrite(STDERR, "\n" . $e->getMessage() . "\n");
    exit(1);
}

echo "\nCreated user {$ids['userId']} with profile $name ({$ids['profileId']})\n";
