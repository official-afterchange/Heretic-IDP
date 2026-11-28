<?php

declare(strict_types=1);

// Applies database/schema.sql (idempotent: every statement is CREATE TABLE IF NOT EXISTS).
// Usage: php bin/migrate.php [--wait]   --wait retries the connection for up to 60 s (containers).

$container = require dirname(__DIR__) . '/config/bootstrap.php';

$wait = in_array('--wait', $argv, true);
$deadline = time() + 60;

while (true) {
    try {
        $db = $container->get(PDO::class);
        break;
    } catch (Throwable $e) {
        if (!$wait || time() >= $deadline) {
            fwrite(STDERR, 'Database connection failed: ' . $e->getMessage() . "\n");
            exit(1);
        }
        fwrite(STDERR, "Waiting for database...\n");
        sleep(2);
    }
}

$sql = (string) file_get_contents(dirname(__DIR__) . '/database/schema.sql');
$sql = preg_replace('/^\s*--.*$/m', '', $sql);

$count = 0;
foreach (explode(';', (string) $sql) as $statement) {
    if (trim($statement) !== '') {
        $db->exec($statement);
        $count++;
    }
}

echo "Schema applied ($count statements).\n";
