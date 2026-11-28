<?php

declare(strict_types=1);

// Applies pending migrations from database/migrations/*.sql, in file name order.
// Applied versions are recorded in schema_migrations, so re-running is safe.
// Usage: php bin/migrate.php [--wait]   --wait retries the connection for up to 60 s (containers).
//
// Migrations must not be edited once merged: add a new file instead.
// MariaDB commits DDL implicitly, so a failing migration may be partially applied.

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

$db->exec(
    'CREATE TABLE IF NOT EXISTS schema_migrations (
        version    VARCHAR(128) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
        applied_at INT UNSIGNED NOT NULL,
        PRIMARY KEY (version)
    ) ENGINE=InnoDB',
);

$applied = array_flip($db->query('SELECT version FROM schema_migrations')->fetchAll(PDO::FETCH_COLUMN));

$files = glob(dirname(__DIR__) . '/database/migrations/*.sql') ?: [];
sort($files, SORT_STRING);

$count = 0;
foreach ($files as $file) {
    $version = basename($file, '.sql');
    if (isset($applied[$version])) {
        continue;
    }

    $sql = preg_replace('/^\s*--.*$/m', '', (string) file_get_contents($file));
    foreach (explode(';', (string) $sql) as $statement) {
        if (trim($statement) !== '') {
            $db->exec($statement);
        }
    }

    $db->prepare('INSERT INTO schema_migrations (version, applied_at) VALUES (?, ?)')
        ->execute([$version, time()]);
    echo "Applied $version\n";
    $count++;
}

echo $count === 0 ? "Database is up to date.\n" : "$count migration(s) applied.\n";
