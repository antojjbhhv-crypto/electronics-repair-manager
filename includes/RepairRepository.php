<?php

declare(strict_types=1);

namespace App;

use InvalidArgumentException;
use PDO;
use Throwable;

class RepairRepository
{
    private const ALLOWED_STATUSES = [
        'Angenommen',
        'Diagnose',
        'Kostenvoranschlag',
        'Wartet auf Freigabe',
        'In Bearbeitung',
        'Wartet auf Ersatzteile',
        'Abholbereit',
        'Abgeschlossen',
        'Storniert'
    ];

    private const DEFAULT_STATUS = 'Angenommen';

    private const COMPLETED_STATUS = 'Abgeschlossen';

    private const CANCELLED_STATUS = 'Storniert';

    private const CREATE_FIELDS = [
        'customer_id',
        'device_type',
        'manufacturer',
        'model',
        'serial_number',
        'issue_description',
        'status'
    ];

    private const UPDATE_FIELDS = [
        'customer_id',
        'device_type',
        'manufacturer',
        'model',
        'serial_number',
        'issue_description'
    ];

    public function __construct(
        private readonly PDO $pdo
    ) {
    }

    /**
     * Create a repair and return its ID.
     */
    public function create(array $data): int
    {
        $this->assertKnownFields($data, self::CREATE_FIELDS);

        $customerId = $this->resolveCustomerId(
            $data['customer_id'] ?? null
        );

        if (!$this->customerExists($customerId)) {
            throw new InvalidArgumentException(
                'Kunde nicht gefunden.'
            );
        }

        $status = $this->resolveStatus(
            $data['status'] ?? self::DEFAULT_STATUS
        );

        $deviceType = $this->requiredString($data, 'device_type');
        $model = $this->requiredString($data, 'model');
        $issueDescription = $this->requiredString(
            $data,
            'issue_description'
        );
        $manufacturer = $this->optionalString($data, 'manufacturer');
        $serialNumber = $this->optionalString($data, 'serial_number');

        return $this->transactional(
            function () use (
                $customerId,
                $deviceType,
                $manufacturer,
                $model,
                $serialNumber,
                $issueDescription,
                $status
            ): int {
                $statement = $this->pdo->prepare("
                    INSERT INTO repairs (
                        customer_id,
                        device_type,
                        manufacturer,
                        model,
                        serial_number,
                        issue_description,
                        status
                    )
                    VALUES (
                        :customer_id,
                        :device_type,
                        :manufacturer,
                        :model,
                        :serial_number,
                        :issue_description,
                        :status
                    )
                ");

                $statement->execute([
                    'customer_id' => $customerId,
                    'device_type' => $deviceType,
                    'manufacturer' => $manufacturer,
                    'model' => $model,
                    'serial_number' => $serialNumber,
                    'issue_description' => $issueDescription,
                    'status' => $status
                ]);

                $repairId = (int) $this->pdo->lastInsertId();

                $this->saveHistory(
                    $repairId,
                    'created',
                    null,
                    $status,
                    null
                );

                return $repairId;
            }
        );
    }

    /**
     * Return all repairs, newest first.
     */
    public function findAll(): array
    {
        $statement = $this->pdo->query($this->selectRepairs() . "
            ORDER BY r.received_at DESC, r.id DESC
        ");

        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Find one repair by ID.
     */
    public function findById(int $id): ?array
    {
        if ($id < 1) {
            return null;
        }

        $statement = $this->pdo->prepare(
            $this->selectRepairs() . "
            WHERE r.id = :id
        ");
        $statement->execute(['id' => $id]);

        $repair = $statement->fetch(PDO::FETCH_ASSOC);

        return $repair === false ? null : $repair;
    }

    /**
     * Return all repairs that are neither archived nor cancelled.
     */
    public function findActive(): array
    {
        $statement = $this->pdo->prepare($this->selectRepairs() . "
            WHERE r.archived_at IS NULL
            AND r.status <> :cancelled
            ORDER BY r.received_at DESC, r.id DESC
        ");

        $statement->execute([
            'cancelled' => self::CANCELLED_STATUS
        ]);

        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Return all archived repairs.
     */
    public function findArchived(): array
    {
        $statement = $this->pdo->query($this->selectRepairs() . "
            WHERE r.archived_at IS NOT NULL
            ORDER BY r.archived_at DESC, r.id DESC
        ");

        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Return all cancelled repairs.
     */
    public function findCancelled(): array
    {
        $statement = $this->pdo->prepare($this->selectRepairs() . "
            WHERE r.status = :cancelled
            ORDER BY r.received_at DESC, r.id DESC
        ");

        $statement->execute([
            'cancelled' => self::CANCELLED_STATUS
        ]);

        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Return the history of one repair, oldest event first.
     */
    public function findHistory(int $repairId): array
    {
        if ($repairId < 1) {
            return [];
        }

        $statement = $this->pdo->prepare("
            SELECT
                h.id,
                h.repair_id,
                h.employee_id,
                e.full_name AS employee_name,
                h.event_type,
                h.old_status,
                h.new_status,
                h.note,
                h.created_at
            FROM repair_history h
            LEFT JOIN employees e ON e.id = h.employee_id
            WHERE h.repair_id = :repair_id
            ORDER BY h.created_at ASC, h.id ASC
        ");

        $statement->execute(['repair_id' => $repairId]);

        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Update editable repair fields.
     *
     * The status is never changed here, use changeStatus().
     *
     * Returns false if the repair does not exist.
     */
    public function update(int $id, array $data): bool
    {
        if ($id < 1) {
            return false;
        }

        if (array_key_exists('status', $data)) {
            throw new InvalidArgumentException(
                'Der Status wird über changeStatus() geändert.'
            );
        }

        $this->assertKnownFields($data, self::UPDATE_FIELDS);

        if (!$this->repairExists($id)) {
            return false;
        }

        $assignments = [];
        $parameters = ['id' => $id];

        if (array_key_exists('customer_id', $data)) {
            $customerId = $this->resolveCustomerId(
                $data['customer_id']
            );

            if (!$this->customerExists($customerId)) {
                throw new InvalidArgumentException(
                    'Kunde nicht gefunden.'
                );
            }

            $assignments[] = 'customer_id = :customer_id';
            $parameters['customer_id'] = $customerId;
        }

        foreach (['device_type', 'model', 'issue_description'] as $field) {
            if (array_key_exists($field, $data)) {
                $assignments[] = "{$field} = :{$field}";
                $parameters[$field] = $this->requiredString(
                    $data,
                    $field
                );
            }
        }

        foreach (['manufacturer', 'serial_number'] as $field) {
            if (array_key_exists($field, $data)) {
                $assignments[] = "{$field} = :{$field}";
                $parameters[$field] = $this->optionalString(
                    $data,
                    $field
                );
            }
        }

        $assignments[] = 'updated_at = CURRENT_TIMESTAMP';

        $statement = $this->pdo->prepare(
            'UPDATE repairs SET '
            . implode(', ', $assignments)
            . ' WHERE id = :id'
        );

        $statement->execute($parameters);

        return true;
    }

    /**
     * Change the status and write the matching history events.
     *
     * Returns false if the repair does not exist or the status
     * is already the requested one.
     */
    public function changeStatus(
        int $id,
        string $newStatus,
        ?string $note = null
    ): bool {
        if ($id < 1) {
            return false;
        }

        $status = $this->resolveStatus($newStatus);
        $note = $this->normalizeNote($note);

        $repair = $this->fetchStatusRow($id);

        if ($repair === null) {
            return false;
        }

        $oldStatus = (string) $repair['status'];

        if ($oldStatus === $status) {
            return false;
        }

        return $this->transactional(
            function () use ($id, $oldStatus, $status, $note): bool {
                if ($status === self::COMPLETED_STATUS) {
                    $statement = $this->pdo->prepare("
                        UPDATE repairs
                        SET
                            status = :status,
                            updated_at = CURRENT_TIMESTAMP,
                            completed_at = COALESCE(
                                completed_at,
                                CURRENT_TIMESTAMP
                            ),
                            archived_at = COALESCE(
                                archived_at,
                                CURRENT_TIMESTAMP
                            )
                        WHERE id = :id
                    ");
                } else {
                    $statement = $this->pdo->prepare("
                        UPDATE repairs
                        SET
                            status = :status,
                            updated_at = CURRENT_TIMESTAMP
                        WHERE id = :id
                    ");
                }

                $statement->execute([
                    'status' => $status,
                    'id' => $id
                ]);

                $this->saveHistory(
                    $id,
                    'status_changed',
                    $oldStatus,
                    $status,
                    $note
                );

                if ($status === self::COMPLETED_STATUS) {
                    $this->saveHistory(
                        $id,
                        'archived',
                        $oldStatus,
                        $status,
                        'Der Auftrag wurde abgeschlossen '
                            . 'und automatisch archiviert.'
                    );
                }

                return true;
            }
        );
    }

    /**
     * Assign or remove the responsible employee.
     *
     * Returns false if the repair does not exist or the assignment
     * did not change.
     */
    public function assignEmployee(
        int $repairId,
        ?int $employeeId,
        ?string $note = null
    ): bool {
        if ($repairId < 1) {
            return false;
        }

        $repair = $this->fetchStatusRow($repairId);

        if ($repair === null) {
            return false;
        }

        $currentEmployeeId = $repair['assigned_employee_id'] === null
            ? null
            : (int) $repair['assigned_employee_id'];

        if ($currentEmployeeId === $employeeId) {
            return false;
        }

        $employeeName = null;

        if ($employeeId !== null) {
            $employee = $this->fetchEmployee($employeeId);

            if ($employee === null) {
                throw new InvalidArgumentException(
                    'Mitarbeiter nicht gefunden.'
                );
            }

            if ((int) $employee['is_active'] !== 1) {
                throw new InvalidArgumentException(
                    'Der Mitarbeiter ist nicht aktiv.'
                );
            }

            $employeeName = (string) $employee['full_name'];
        }

        $note = $this->normalizeNote($note);

        return $this->transactional(
            function () use (
                $repairId,
                $employeeId,
                $employeeName,
                $note
            ): bool {
                $statement = $this->pdo->prepare("
                    UPDATE repairs
                    SET
                        assigned_employee_id = :employee_id,
                        updated_at = CURRENT_TIMESTAMP
                    WHERE id = :id
                ");

                $statement->execute([
                    'employee_id' => $employeeId,
                    'id' => $repairId
                ]);

                $this->saveHistory(
                    $repairId,
                    'employee_assigned',
                    null,
                    null,
                    $this->assignmentNote($employeeName, $note)
                );

                return true;
            }
        );
    }

    /**
     * Add a note to the repair history.
     */
    public function addNote(int $repairId, string $note): int
    {
        if ($repairId < 1) {
            throw new InvalidArgumentException(
                'Ungültige Reparatur-ID.'
            );
        }

        $text = trim($note);

        if ($text === '') {
            throw new InvalidArgumentException(
                'Die Notiz darf nicht leer sein.'
            );
        }

        if (!$this->repairExists($repairId)) {
            throw new InvalidArgumentException(
                'Reparatur nicht gefunden.'
            );
        }

        return $this->saveHistory(
            $repairId,
            'note_added',
            null,
            null,
            $text
        );
    }

    private function selectRepairs(): string
    {
        return "
            SELECT
                r.id,
                r.customer_id,
                c.full_name AS customer_name,
                r.assigned_employee_id,
                e.full_name AS assigned_employee_name,
                r.device_type,
                r.manufacturer,
                r.model,
                r.serial_number,
                r.issue_description,
                r.status,
                r.received_at,
                r.updated_at,
                r.completed_at,
                r.archived_at
            FROM repairs r
            INNER JOIN customers c ON c.id = r.customer_id
            LEFT JOIN employees e ON e.id = r.assigned_employee_id
        ";
    }

    private function fetchStatusRow(int $id): ?array
    {
        $statement = $this->pdo->prepare("
            SELECT
                id,
                status,
                assigned_employee_id,
                completed_at,
                archived_at
            FROM repairs
            WHERE id = :id
        ");
        $statement->execute(['id' => $id]);

        $repair = $statement->fetch(PDO::FETCH_ASSOC);

        return $repair === false ? null : $repair;
    }

    private function fetchEmployee(int $id): ?array
    {
        $statement = $this->pdo->prepare("
            SELECT id, full_name, is_active
            FROM employees
            WHERE id = :id
        ");
        $statement->execute(['id' => $id]);

        $employee = $statement->fetch(PDO::FETCH_ASSOC);

        return $employee === false ? null : $employee;
    }

    private function repairExists(int $id): bool
    {
        $statement = $this->pdo->prepare("
            SELECT 1
            FROM repairs
            WHERE id = :id
        ");
        $statement->execute(['id' => $id]);

        return $statement->fetchColumn() !== false;
    }

    private function customerExists(int $id): bool
    {
        $statement = $this->pdo->prepare("
            SELECT 1
            FROM customers
            WHERE id = :id
        ");
        $statement->execute(['id' => $id]);

        return $statement->fetchColumn() !== false;
    }

    private function saveHistory(
        int $repairId,
        string $eventType,
        ?string $oldStatus,
        ?string $newStatus,
        ?string $note,
        ?int $employeeId = null
    ): int {
        $statement = $this->pdo->prepare("
            INSERT INTO repair_history (
                repair_id,
                employee_id,
                event_type,
                old_status,
                new_status,
                note
            )
            VALUES (
                :repair_id,
                :employee_id,
                :event_type,
                :old_status,
                :new_status,
                :note
            )
        ");

        $statement->execute([
            'repair_id' => $repairId,
            'employee_id' => $employeeId,
            'event_type' => $eventType,
            'old_status' => $oldStatus,
            'new_status' => $newStatus,
            'note' => $note
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    /**
     * Run the operation inside a transaction.
     *
     * An already open transaction is reused, no nested transactions.
     */
    private function transactional(callable $operation): mixed
    {
        if ($this->pdo->inTransaction()) {
            return $operation();
        }

        $this->pdo->beginTransaction();

        try {
            $result = $operation();
            $this->pdo->commit();

            return $result;

        } catch (Throwable $error) {

            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }

            throw $error;
        }
    }

    private function assignmentNote(
        ?string $employeeName,
        ?string $note
    ): string {
        $text = $employeeName === null
            ? 'Die Mitarbeiterzuweisung wurde entfernt.'
            : "Mitarbeiter zugewiesen: {$employeeName}.";

        if ($note !== null) {
            $text .= " Notiz: {$note}";
        }

        return $text;
    }

    private function resolveCustomerId(mixed $value): int
    {
        $customerId = filter_var($value, FILTER_VALIDATE_INT);

        if ($customerId === false || $customerId < 1) {
            throw new InvalidArgumentException(
                'Ungültige Kunden-ID.'
            );
        }

        return $customerId;
    }

    private function resolveStatus(string $status): string
    {
        $status = trim($status);

        if (!in_array($status, self::ALLOWED_STATUSES, true)) {
            throw new InvalidArgumentException(
                'Ungültiger Reparaturstatus.'
            );
        }

        return $status;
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

    private function normalizeNote(?string $note): ?string
    {
        if ($note === null) {
            return null;
        }

        $note = trim($note);

        return $note === '' ? null : $note;
    }
}
