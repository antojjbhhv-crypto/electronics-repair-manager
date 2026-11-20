<?php

declare(strict_types=1);

namespace App;

use InvalidArgumentException;
use PDO;

class EmployeeRepository
{
    private const CREATE_FIELDS = [
        'full_name',
        'role',
        'is_active'
    ];

    private const UPDATE_FIELDS = [
        'full_name',
        'role',
        'is_active'
    ];

    public function __construct(
        private readonly PDO $pdo
    ) {
    }

    /**
     * Create an employee and return its ID.
     */
    public function create(array $data): int
    {
        $this->assertKnownFields($data, self::CREATE_FIELDS);

        $isActive = array_key_exists('is_active', $data)
            ? $this->resolveActive($data['is_active'])
            : 1;

        $statement = $this->pdo->prepare("
            INSERT INTO employees (full_name, role, is_active)
            VALUES (:full_name, :role, :is_active)
        ");

        $statement->execute([
            'full_name' => $this->requiredString($data, 'full_name'),
            'role' => $this->requiredString($data, 'role'),
            'is_active' => $isActive
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    /**
     * Return all employees, active ones first.
     */
    public function findAll(): array
    {
        $statement = $this->pdo->query($this->selectEmployees() . "
            ORDER BY is_active DESC, full_name COLLATE NOCASE ASC, id ASC
        ");

        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Return all active employees.
     */
    public function findActive(): array
    {
        $statement = $this->pdo->query($this->selectEmployees() . "
            WHERE is_active = 1
            ORDER BY full_name COLLATE NOCASE ASC, id ASC
        ");

        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Find one employee by ID.
     */
    public function findById(int $id): ?array
    {
        if ($id < 1) {
            return null;
        }

        $statement = $this->pdo->prepare(
            $this->selectEmployees() . "
            WHERE id = :id
        ");
        $statement->execute(['id' => $id]);

        $employee = $statement->fetch(PDO::FETCH_ASSOC);

        return $employee === false ? null : $employee;
    }

    /**
     * Update employee data.
     *
     * Returns false if the employee does not exist.
     */
    public function update(int $id, array $data): bool
    {
        if ($id < 1) {
            return false;
        }

        $this->assertKnownFields($data, self::UPDATE_FIELDS);

        if ($this->findById($id) === null) {
            return false;
        }

        $assignments = [];
        $parameters = ['id' => $id];

        if (array_key_exists('full_name', $data)) {
            $assignments[] = 'full_name = :full_name';
            $parameters['full_name'] = $this->requiredString(
                $data,
                'full_name'
            );
        }

        if (array_key_exists('role', $data)) {
            $assignments[] = 'role = :role';
            $parameters['role'] = $this->requiredString($data, 'role');
        }

        if (array_key_exists('is_active', $data)) {
            $assignments[] = 'is_active = :is_active';
            $parameters['is_active'] = $this->resolveActive(
                $data['is_active']
            );
        }

        if ($assignments === []) {
            return true;
        }

        $statement = $this->pdo->prepare(
            'UPDATE employees SET '
            . implode(', ', $assignments)
            . ' WHERE id = :id'
        );

        $statement->execute($parameters);

        return true;
    }

    /**
     * Mark an employee as inactive.
     *
     * Returns false if the employee does not exist or is already inactive.
     */
    public function deactivate(int $id): bool
    {
        return $this->setActive($id, 0);
    }

    /**
     * Mark an employee as active again.
     *
     * Returns false if the employee does not exist or is already active.
     */
    public function activate(int $id): bool
    {
        return $this->setActive($id, 1);
    }

    private function setActive(int $id, int $isActive): bool
    {
        if ($id < 1) {
            return false;
        }

        $statement = $this->pdo->prepare("
            UPDATE employees
            SET is_active = :is_active
            WHERE id = :id AND is_active <> :is_active
        ");

        $statement->execute([
            'is_active' => $isActive,
            'id' => $id
        ]);

        return $statement->rowCount() > 0;
    }

    private function selectEmployees(): string
    {
        return "
            SELECT id, full_name, role, is_active, created_at
            FROM employees
        ";
    }

    private function assertKnownFields(
        array $data,
        array $allowedFields
    ): void {
        foreach (array_keys($data) as $field) {
            if (!in_array($field, $allowedFields, true)) {
                throw new InvalidArgumentException(
                    "Unbekanntes Feld: {$field}"
                );
            }
        }
    }

    private function requiredString(array $data, string $field): string
    {
        $value = $data[$field] ?? null;

        if (!is_string($value) || trim($value) === '') {
            throw new InvalidArgumentException(
                "Feld darf nicht leer sein: {$field}"
            );
        }

        return trim($value);
    }

    private function resolveActive(mixed $value): int
    {
        if (is_bool($value)) {
            return $value ? 1 : 0;
        }

        if ($value === 0 || $value === 1) {
            return $value;
        }

        if ($value === '0' || $value === '1') {
            return (int) $value;
        }

        throw new InvalidArgumentException(
            'Ungültiger Wert für is_active.'
        );
    }
}
