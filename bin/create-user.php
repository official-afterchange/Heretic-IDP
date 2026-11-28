<?php

declare(strict_types=1);

// Creates an account and its player profile (no registration endpoint yet).
// Usage: php bin/create-user.php <email> <playerName>
// The password is read from STDIN (one line), e.g.:  echo "secret" | php bin/create-user.php a@b.c Steve

use Heretic\Idp\Repository\ProfileRepository;
use Heretic\Idp\Repository\UserRepository;
use Heretic\Idp\Support\PlayerName;

$container = require dirname(__DIR__) . '/config/bootstrap.php';

[, $email, $name] = $argv + [null, null, null];

if (!is_string($email) || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
    fwrite(STDERR, "Usage: php bin/create-user.php <email> <playerName>\n");
    exit(1);
}
if (!is_string($name) || !PlayerName::isValid($name)) {
    fwrite(STDERR, "Player name must be 3-16 characters: letters, digits, underscore.\n");
    exit(1);
}

fwrite(STDERR, 'Password: ');
$password = rtrim((string) fgets(STDIN), "\r\n");
if (strlen($password) < 8) {
    fwrite(STDERR, "\nPassword must be at least 8 characters.\n");
    exit(1);
}

$db = $container->get(PDO::class);
$users = $container->get(UserRepository::class);
$profiles = $container->get(ProfileRepository::class);

if ($users->findByEmail($email) !== null) {
    fwrite(STDERR, "\nEmail already registered.\n");
    exit(1);
}
if ($profiles->findByName($name) !== null) {
    fwrite(STDERR, "\nPlayer name already taken.\n");
    exit(1);
}

$db->beginTransaction();
try {
    $userId = $users->create($email, password_hash($password, PASSWORD_DEFAULT));
    $profileId = $profiles->create($userId, $name);
    $db->commit();
} catch (Throwable $e) {
    $db->rollBack();
    throw $e;
}

echo "\nCreated user $userId with profile $name ($profileId)\n";
