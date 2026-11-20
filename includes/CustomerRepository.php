<?php

declare(strict_types=1);

namespace App;

use InvalidArgumentException;
use PDO;

class CustomerRepository
{
    private const CREATE_FIELDS = [
        'full_name',
        'phone',
        'email'
    ];

    private const UPDATE_FIELDS = [
        'full_name',
        'phone',
        'email'
    ];

    public function __construct(
        private readonly PDO $pdo
    ) {
    }

    /**
     * Create a customer and return its ID.
     */
    public function create(array $data): int
    {
        $this->assertKnownFields($data, self::CREATE_FIELDS);

        $statement = $this->pdo->prepare("
            INSERT INTO customers (full_name, phone, email)
            VALUES (:full_name, :phone, :email)
        ");

        $statement->execute([
            'full_name' => $this->requiredString($data, 'full_name'),
            'phone' => $this->optionalString($data, 'phone'),
            'email' => $this->optionalEmail($data)
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    /**
     * Return all customers, sorted by name.
     */
    public function findAll(): array
    {
        $statement = $this->pdo->query($this->selectCustomers() . "
            ORDER BY full_name COLLATE NOCASE ASC, id ASC
        ");

        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Find one customer by ID.
     */
    public function findById(int $id): ?array
    {
        if ($id < 1) {
            return null;
        }

        $statement = $this->pdo->prepare(
            $this->selectCustomers() . "
            WHERE id = :id
        ");
        $statement->execute(['id' => $id]);

        $customer = $statement->fetch(PDO::FETCH_ASSOC);

        return $customer === false ? null : $customer;
    }

    /**
     * Update customer data.
     *
     * Returns false if the customer does not exist.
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

        if (array_key_exists('phone', $data)) {
            $assignments[] = 'phone = :phone';
            $parameters['phone'] = $this->optionalString(
                $data,
                'phone'
            );
        }

        if (array_key_exists('email', $data)) {
            $assignments[] = 'email = :email';
            $parameters['email'] = $this->optionalEmail($data);
        }

        if ($assignments === []) {
            return true;
        }

        $statement = $this->pdo->prepare(
            'UPDATE customers SET '
            . implode(', ', $assignments)
            . ' WHERE id = :id'
        );

        $statement->execute($parameters);

        return true;
    }

    /**
     * Search customers by name, phone or email.
     */
    public function search(string $query): array
    {
        $query = trim($query);

        if ($query === '') {
            return $this->findAll();
        }

        $pattern = '%' . $this->escapeLike($query) . '%';

        $statement = $this->pdo->prepare(
            $this->selectCustomers() . "
            WHERE full_name LIKE :pattern ESCAPE '\\'
                OR phone LIKE :pattern ESCAPE '\\'
                OR email LIKE :pattern ESCAPE '\\'
            ORDER BY full_name COLLATE NOCASE ASC, id ASC
        ");

        $statement->execute(['pattern' => $pattern]);

        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }

    private function selectCustomers(): string
    {
        return "
            SELECT id, full_name, phone, email, created_at
            FROM customers
        ";
    }

    private function escapeLike(string $value): string
    {
        return str_replace(
            ['\\', '%', '_'],
            ['\\\\', '\\%', '\\_'],
            $value
        );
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

    private function optionalString(array $data, string $field): ?string
    {
        $value = $data[$field] ?? null;

        if ($value === null) {
            return null;
        }

        if (!is_string($value)) {
            throw new InvalidArgumentException(
                "Ungültiger Wert für Feld: {$field}"
            );
        }

        $value = trim($value);

        return $value === '' ? null : $value;
    }

    private function optionalEmail(array $data): ?string
    {
        $email = $this->optionalString($data, 'email');

        if ($email === null) {
            return null;
        }

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new InvalidArgumentException(
                'Die E-Mail-Adresse ist ungültig.'
            );
        }

        return $email;
    }
}
