<?php

declare(strict_types=1);

const DATABASE_SCHEMA_VERSION = 2;

function getDatabaseConnection(?string $databasePath = null): PDO
{
    $databaseDirectory = dirname(__DIR__) . '/database';

    if ($databasePath === null) {
        if (!is_dir($databaseDirectory)) {
            if (!mkdir($databaseDirectory, 0775, true) && !is_dir($databaseDirectory)) {
                throw new RuntimeException(
                    'Das Datenbankverzeichnis konnte nicht erstellt werden.'
                );
            }
        }

        $databasePath = $databaseDirectory . '/repairs.sqlite';
    }

    $pdo = new PDO('sqlite:' . $databasePath);

    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);

    // Must be enabled for every connection and before any transaction.
    $pdo->exec('PRAGMA foreign_keys = ON');

    $foreignKeys = (int) $pdo->query('PRAGMA foreign_keys')->fetchColumn();

    if ($foreignKeys !== 1) {
        throw new RuntimeException(
            'Die Fremdschlüsselprüfung konnte nicht aktiviert werden.'
        );
    }

    $version = (int) $pdo->query('PRAGMA user_version')->fetchColumn();

    if ($version === DATABASE_SCHEMA_VERSION) {
        return $pdo;
    }

    if ($version === 1) {
        upgradeDatabaseFromVersionOne(
            $pdo,
            $databaseDirectory . '/migrations/002_details_changed_event.sql'
        );

        return $pdo;
    }

    if ($version !== 0) {
        throw new RuntimeException(
            'Unbekannte Datenbankversion: ' . $version . '. '
            . 'Bitte prüfen Sie die Installation.'
        );
    }

    $tables = $pdo->query("
        SELECT name
        FROM sqlite_master
        WHERE type = 'table'
        AND name NOT LIKE 'sqlite_%'
    ")->fetchAll(PDO::FETCH_COLUMN);

    if ($tables !== []) {
        throw new RuntimeException(
            'Diese Datenbank hat ein älteres Format (Version 0) und wird '
            . 'nicht automatisch umgewandelt. Bitte führen Sie zuerst '
            . '"php migrate.php" aus.'
        );
    }

    initializeSchema(
        $pdo,
        $databaseDirectory . '/schema.sql'
    );

    return $pdo;
}

function upgradeDatabaseFromVersionOne(PDO $pdo, string $migrationPath): void
{
    $migration = file_get_contents($migrationPath);

    if ($migration === false) {
        throw new RuntimeException(
            'Die Migration auf Version 2 konnte nicht geladen werden.'
        );
    }

    $pdo->beginTransaction();

    try {
        $pdo->exec($migration);

        $version = (int) $pdo
            ->query('PRAGMA user_version')
            ->fetchColumn();

        if ($version !== DATABASE_SCHEMA_VERSION) {
            throw new RuntimeException(
                'Die Datenbank konnte nicht auf Version '
                . DATABASE_SCHEMA_VERSION . ' gebracht werden.'
            );
        }

        $foreignKeyErrors = $pdo
            ->query('PRAGMA foreign_key_check')
            ->fetchAll(PDO::FETCH_ASSOC);

        if ($foreignKeyErrors !== []) {
            throw new RuntimeException(
                'Die Fremdschlüsselprüfung nach der Migration ist fehlgeschlagen.'
            );
        }

        $pdo->commit();
    } catch (Throwable $error) {

        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        throw $error;
    }
}

function initializeSchema(PDO $pdo, string $schemaPath): void
{
    $schema = file_get_contents($schemaPath);

    if ($schema === false) {
        throw new RuntimeException(
            'Das Datenbankschema konnte nicht geladen werden.'
        );
    }

    $pdo->beginTransaction();

    try {
        $pdo->exec($schema);

        $version = (int) $pdo
            ->query('PRAGMA user_version')
            ->fetchColumn();

        if ($version !== DATABASE_SCHEMA_VERSION) {
            throw new RuntimeException(
                'Die Datenbank konnte nicht auf Version '
                . DATABASE_SCHEMA_VERSION . ' gebracht werden.'
            );
        }

        $pdo->commit();
    } catch (Throwable $error) {

        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        throw $error;
    }
}
