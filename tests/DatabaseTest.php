<?php

declare(strict_types=1);

namespace Tests;

use PDO;
use PHPUnit\Framework\TestCase;
use RuntimeException;

require_once dirname(__DIR__) . '/config/database.php';

final class DatabaseTest extends TestCase
{
    private array $files = [];

    protected function tearDown(): void
    {
        foreach ($this->files as $file) {
            if (is_file($file)) {
                unlink($file);
            }
        }

        $this->files = [];

        parent::tearDown();
    }

    private function tempDatabase(): string
    {
        $path = tempnam(sys_get_temp_dir(), 'wm_db_test_');

        if ($path === false) {
            throw new RuntimeException(
                'Could not create temporary database.'
            );
        }

        $this->files[] = $path;

        return $path;
    }

    private function tableNames(PDO $pdo): array
    {
        return $pdo->query("
            SELECT name
            FROM sqlite_master
            WHERE type = 'table' AND name NOT LIKE 'sqlite_%'
            ORDER BY name
        ")->fetchAll(PDO::FETCH_COLUMN);
    }

    public function testInitializesEmptyDatabase(): void
    {
        $path = $this->tempDatabase();

        $pdo = getDatabaseConnection($path);

        self::assertSame(
            ['customers', 'employees', 'repair_history', 'repairs'],
            $this->tableNames($pdo)
        );

        self::assertSame(
            DATABASE_SCHEMA_VERSION,
            (int) $pdo->query('PRAGMA user_version')->fetchColumn()
        );
        self::assertSame(2, DATABASE_SCHEMA_VERSION);

        self::assertSame(
            1,
            (int) $pdo->query('PRAGMA foreign_keys')->fetchColumn()
        );

        self::assertSame(
            'ok',
            $pdo->query('PRAGMA integrity_check')->fetchColumn()
        );

        self::assertSame(
            [],
            $pdo->query('PRAGMA foreign_key_check')->fetchAll()
        );
    }

    public function testKeepsCurrentDatabaseUnchanged(): void
    {
        $path = $this->tempDatabase();

        $pdo = getDatabaseConnection($path);

        $pdo->exec("
            INSERT INTO customers (full_name)
            VALUES ('Max Mustermann')
        ");

        $customerId = (int) $pdo->lastInsertId();

        $pdo->exec("
            INSERT INTO repairs (
                customer_id,
                device_type,
                model,
                issue_description
            )
            VALUES (
                {$customerId},
                'Laptop',
                'ThinkPad T14 Gen 2',
                'Akku lädt nicht'
            )
        ");

        $pdo = null;
        gc_collect_cycles();
        clearstatcache();

        $hashBefore = hash_file('sha256', $path);

        $second = getDatabaseConnection($path);

        self::assertSame(
            1,
            (int) $second->query('SELECT COUNT(*) FROM repairs')->fetchColumn()
        );

        self::assertSame(
            'ThinkPad T14 Gen 2',
            $second->query('SELECT model FROM repairs WHERE id = 1')
                ->fetchColumn()
        );

        self::assertSame(
            DATABASE_SCHEMA_VERSION,
            (int) $second->query('PRAGMA user_version')->fetchColumn()
        );

        $second = null;
        gc_collect_cycles();
        clearstatcache();

        self::assertSame($hashBefore, hash_file('sha256', $path));
    }

    public function testMigratesVersionOneDatabaseAndPreservesHistory(): void
    {
        $path = $this->tempDatabase();

        $pdo = getDatabaseConnection($path);

        $pdo->exec("
            INSERT INTO customers (full_name)
            VALUES ('Max Mustermann')
        ");

        $customerId = (int) $pdo->lastInsertId();

        $pdo->exec("
            INSERT INTO repairs (
                customer_id,
                device_type,
                model,
                issue_description
            )
            VALUES (
                {$customerId},
                'Laptop',
                'ThinkPad T14 Gen 2',
                'Akku lädt nicht'
            )
        ");

        $repairId = (int) $pdo->lastInsertId();

        $pdo->exec("
            INSERT INTO repair_history (
                repair_id,
                event_type,
                new_status,
                note
            )
            VALUES (
                {$repairId},
                'created',
                'Angenommen',
                'Angelegt'
            )
        ");

        // Rebuild the history table with the version 1 CHECK constraint.
        $pdo->exec("
            CREATE TABLE repair_history_v1 (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                repair_id INTEGER NOT NULL,
                employee_id INTEGER,
                event_type TEXT NOT NULL CHECK (
                    event_type IN (
                        'created',
                        'status_changed',
                        'note_added',
                        'employee_assigned',
                        'archived',
                        'migration_imported'
                    )
                ),
                old_status TEXT,
                new_status TEXT,
                note TEXT,
                created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
                FOREIGN KEY (repair_id)
                    REFERENCES repairs(id) ON DELETE RESTRICT,
                FOREIGN KEY (employee_id)
                    REFERENCES employees(id) ON DELETE SET NULL
            )
        ");
        $pdo->exec("
            INSERT INTO repair_history_v1 (
                id, repair_id, employee_id, event_type,
                old_status, new_status, note, created_at
            )
            SELECT
                id, repair_id, employee_id, event_type,
                old_status, new_status, note, created_at
            FROM repair_history
        ");
        $pdo->exec('DROP TABLE repair_history');
        $pdo->exec(
            'ALTER TABLE repair_history_v1 RENAME TO repair_history'
        );
        $pdo->exec(
            'CREATE INDEX idx_history_repair ON repair_history(repair_id)'
        );
        $pdo->exec('PRAGMA user_version = 1');

        $pdo = null;
        gc_collect_cycles();
        clearstatcache();

        $migrated = getDatabaseConnection($path);

        self::assertSame(
            DATABASE_SCHEMA_VERSION,
            (int) $migrated->query('PRAGMA user_version')->fetchColumn()
        );
        self::assertSame(
            1,
            (int) $migrated->query(
                'SELECT COUNT(*) FROM repair_history'
            )->fetchColumn()
        );
        self::assertSame(
            'Angelegt',
            $migrated->query(
                'SELECT note FROM repair_history WHERE id = 1'
            )->fetchColumn()
        );

        $migrated->exec("
            INSERT INTO repair_history (
                repair_id,
                event_type,
                note
            )
            VALUES (
                {$repairId},
                'details_changed',
                'Auftragsdaten geändert: Modell: alt → neu'
            )
        ");

        self::assertSame(
            2,
            (int) $migrated->query(
                'SELECT COUNT(*) FROM repair_history'
            )->fetchColumn()
        );
        self::assertSame(
            [],
            $migrated->query('PRAGMA foreign_key_check')->fetchAll()
        );
    }

    public function testRefusesLegacyDatabase(): void
    {
        $path = $this->tempDatabase();

        $legacySchema = file_get_contents(
            dirname(__DIR__) . '/database/legacy_v0_schema.sql'
        );

        self::assertIsString($legacySchema);

        $legacy = new PDO('sqlite:' . $path);
        $legacy->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $legacy->exec($legacySchema);
        $legacy->exec("
            INSERT INTO repairs (
                customer_name,
                device_type,
                model,
                issue_description
            )
            VALUES (
                'Max Mustermann',
                'Laptop',
                'ThinkPad T14 Gen 2',
                'Akku lädt nicht'
            )
        ");

        $legacy = null;
        gc_collect_cycles();
        clearstatcache();

        $hashBefore = hash_file('sha256', $path);

        try {
            getDatabaseConnection($path);
            self::fail('A legacy database must not be migrated implicitly.');
        } catch (RuntimeException $error) {
            self::assertStringContainsString(
                'migrate.php',
                $error->getMessage()
            );
        }

        gc_collect_cycles();
        clearstatcache();

        $check = new PDO('sqlite:' . $path);
        $check->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

        self::assertSame(['repairs'], $this->tableNames($check));
        self::assertSame(
            1,
            (int) $check->query('SELECT COUNT(*) FROM repairs')->fetchColumn()
        );
        self::assertSame(
            0,
            (int) $check->query('PRAGMA user_version')->fetchColumn()
        );

        $check = null;
        gc_collect_cycles();
        clearstatcache();

        self::assertSame($hashBefore, hash_file('sha256', $path));
    }
}
