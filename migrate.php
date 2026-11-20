<?php

declare(strict_types=1);

$databasePath = $argv[1]
    ?? __DIR__ . '/database/repairs.sqlite';

$migrationPath = __DIR__
    . '/database/migrations/001_service_center.sql';

if (!is_file($databasePath)) {
    fwrite(STDERR, "Database file not found.\n");
    exit(1);
}

if (!is_file($migrationPath)) {
    fwrite(STDERR, "Migration file not found.\n");
    exit(1);
}

try {
    $pdo = new PDO('sqlite:' . $databasePath);

    $pdo->setAttribute(
        PDO::ATTR_ERRMODE,
        PDO::ERRMODE_EXCEPTION
    );

    $pdo->exec('PRAGMA foreign_keys = ON');

    $version = (int) $pdo
        ->query('PRAGMA user_version')
        ->fetchColumn();

    if ($version !== 0) {
        throw new RuntimeException(
            "Unexpected database version: {$version}"
        );
    }

    $table = $pdo->query("
        SELECT name
        FROM sqlite_master
        WHERE type = 'table'
        AND name = 'repairs'
    ")->fetchColumn();

    if ($table === false) {
        throw new RuntimeException(
            'Legacy repairs table not found.'
        );
    }

    $columns = $pdo->query(
        'PRAGMA table_info(repairs)'
    )->fetchAll(PDO::FETCH_COLUMN, 1);

    $requiredColumns = [
        'id',
        'customer_name',
        'device_type',
        'model',
        'issue_description',
        'status',
        'received_at'
    ];

    foreach ($requiredColumns as $column) {
        if (!in_array($column, $columns, true)) {
            throw new RuntimeException(
                "Unexpected legacy schema: missing {$column}"
            );
        }
    }

    $before = (int) $pdo
        ->query('SELECT COUNT(*) FROM repairs')
        ->fetchColumn();

    $migration = file_get_contents($migrationPath);

    if ($migration === false) {
        throw new RuntimeException(
            'Could not read migration file.'
        );
    }

    $pdo->beginTransaction();

    $pdo->exec($migration);

    $after = (int) $pdo
        ->query('SELECT COUNT(*) FROM repairs')
        ->fetchColumn();

    if ($before !== $after) {
        throw new RuntimeException(
            'Repair count mismatch after migration.'
        );
    }

    $foreignKeyErrors = $pdo
        ->query('PRAGMA foreign_key_check')
        ->fetchAll(PDO::FETCH_ASSOC);

    if ($foreignKeyErrors !== []) {
        throw new RuntimeException(
            'Foreign key validation failed.'
        );
    }

    $pdo->commit();

    echo "Migration completed successfully.\n";
    echo "Database version: "
        . $pdo->query('PRAGMA user_version')->fetchColumn()
        . "\n";

    echo "Repairs before: {$before}\n";
    echo "Repairs after: {$after}\n";

} catch (Throwable $error) {

    if (isset($pdo) && $pdo->inTransaction()) {
        $pdo->rollBack();
    }

    fwrite(STDERR, "Migration failed: "
        . $error->getMessage() . "\n");

    exit(1);
}
