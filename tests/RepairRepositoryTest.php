<?php

declare(strict_types=1);

namespace Tests;

use App\RepairRepository;
use InvalidArgumentException;
use PDO;
use PDOException;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class RepairRepositoryTest extends TestCase
{
    private PDO $pdo;

    private RepairRepository $repository;

    private string $databasePath;

    protected function setUp(): void
    {
        parent::setUp();

        $databasePath = tempnam(
            sys_get_temp_dir(),
            'repair_test_'
        );

        if ($databasePath === false) {
            throw new RuntimeException(
                'Could not create temporary database.'
            );
        }

        $this->databasePath = $databasePath;

        $this->pdo = new PDO(
            'sqlite:' . $this->databasePath
        );

        $this->pdo->setAttribute(
            PDO::ATTR_ERRMODE,
            PDO::ERRMODE_EXCEPTION
        );

        $this->pdo->setAttribute(
            PDO::ATTR_DEFAULT_FETCH_MODE,
            PDO::FETCH_ASSOC
        );

        $this->pdo->exec('PRAGMA foreign_keys = ON');

        $schema = file_get_contents(
            dirname(__DIR__) . '/database/schema.sql'
        );

        if ($schema === false) {
            throw new RuntimeException(
                'Could not read database schema.'
            );
        }

        $this->pdo->exec($schema);

        $this->repository = new RepairRepository($this->pdo);
    }

    protected function tearDown(): void
    {
        unset($this->repository);
        unset($this->pdo);

        gc_collect_cycles();

        if (isset($this->databasePath) && is_file($this->databasePath)) {
            unlink($this->databasePath);
        }

        parent::tearDown();
    }

    private function createCustomer(
        string $fullName = 'Max Mustermann'
    ): int {
        $statement = $this->pdo->prepare("
            INSERT INTO customers (full_name)
            VALUES (:full_name)
        ");
        $statement->execute(['full_name' => $fullName]);

        return (int) $this->pdo->lastInsertId();
    }

    private function createEmployee(
        string $fullName = 'Erika Musterfrau',
        int $isActive = 1
    ): int {
        $statement = $this->pdo->prepare("
            INSERT INTO employees (full_name, role, is_active)
            VALUES (:full_name, 'Technikerin', :is_active)
        ");
        $statement->execute([
            'full_name' => $fullName,
            'is_active' => $isActive
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    private function validRepair(array $overrides = []): array
    {
        return array_merge([
            'customer_id' => $this->createCustomer(),
            'device_type' => 'Laptop',
            'model' => 'ThinkPad T14',
            'issue_description' => 'Akku lädt nicht'
        ], $overrides);
    }

    private function historyFor(int $repairId): array
    {
        $statement = $this->pdo->prepare("
            SELECT *
            FROM repair_history
            WHERE repair_id = :repair_id
            ORDER BY id
        ");
        $statement->execute(['repair_id' => $repairId]);

        return $statement->fetchAll();
    }

    private function countRepairs(): int
    {
        return (int) $this->pdo
            ->query('SELECT COUNT(*) FROM repairs')
            ->fetchColumn();
    }

    public function testCreateStoresRepairWithExistingCustomer(): void
    {
        $customerId = $this->createCustomer('Max Mustermann');

        $id = $this->repository->create([
            'customer_id' => $customerId,
            'device_type' => 'Laptop',
            'manufacturer' => 'Lenovo',
            'model' => 'ThinkPad T14 Gen 2',
            'serial_number' => 'SN-123',
            'issue_description' => 'Akku lädt nicht'
        ]);

        self::assertGreaterThan(0, $id);

        $repair = $this->repository->findById($id);

        self::assertNotNull($repair);
        self::assertSame('Max Mustermann', $repair['customer_name']);
        self::assertSame('Lenovo', $repair['manufacturer']);
        self::assertSame('SN-123', $repair['serial_number']);
        self::assertSame('Angenommen', $repair['status']);
        self::assertNotNull($repair['received_at']);
        self::assertNotNull($repair['updated_at']);

        $history = $this->historyFor($id);

        self::assertCount(1, $history);
        self::assertSame('created', $history[0]['event_type']);
        self::assertSame('Angenommen', $history[0]['new_status']);
        self::assertNull($history[0]['employee_id']);
    }

    public function testCreateRejectsMissingCustomer(): void
    {
        self::assertSame(0, $this->countRepairs());

        $this->expectException(InvalidArgumentException::class);

        $this->repository->create([
            'customer_id' => 999,
            'device_type' => 'Laptop',
            'model' => 'ThinkPad T14',
            'issue_description' => 'Akku lädt nicht'
        ]);
    }

    public function testCreateUsesDefaultStatus(): void
    {
        $id = $this->repository->create($this->validRepair());

        $repair = $this->repository->findById($id);

        self::assertSame('Angenommen', $repair['status']);
    }

    public function testCreateRejectsInvalidStatus(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->repository->create(
            $this->validRepair(['status' => 'Unbekannt'])
        );
    }

    public function testCreateRejectsEmptyRequiredField(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->repository->create(
            $this->validRepair(['model' => '   '])
        );
    }

    public function testFindAllReturnsRepairsWithCustomerName(): void
    {
        $firstId = $this->repository->create($this->validRepair());
        $secondId = $this->repository->create(
            $this->validRepair([
                'customer_id' => $this->createCustomer(
                    'Erika Musterfrau'
                )
            ])
        );

        $repairs = $this->repository->findAll();

        self::assertCount(2, $repairs);
        self::assertSame(
            [$secondId, $firstId],
            array_map('intval', array_column($repairs, 'id'))
        );
        self::assertSame('Erika Musterfrau', $repairs[0]['customer_name']);
        self::assertSame('Max Mustermann', $repairs[1]['customer_name']);
        self::assertNull($repairs[0]['assigned_employee_name']);
    }

    public function testFindByIdReturnsRepairWithJoinedNames(): void
    {
        $employeeId = $this->createEmployee('Anna Technikerin');

        $id = $this->repository->create($this->validRepair());

        $this->repository->assignEmployee($id, $employeeId);

        $repair = $this->repository->findById($id);

        self::assertSame('Max Mustermann', $repair['customer_name']);
        self::assertSame(
            'Anna Technikerin',
            $repair['assigned_employee_name']
        );
        self::assertSame($employeeId, (int) $repair['assigned_employee_id']);
    }

    public function testFindByIdReturnsNullForMissingRepair(): void
    {
        self::assertNull($this->repository->findById(999));
        self::assertNull($this->repository->findById(0));
    }

    public function testUpdateChangesEditableFields(): void
    {
        $id = $this->repository->create($this->validRepair());

        $result = $this->repository->update($id, [
            'model' => 'ThinkPad T14 Gen 2',
            'manufacturer' => 'Lenovo',
            'issue_description' => 'Akku lädt nicht mehr'
        ]);

        self::assertTrue($result);

        $repair = $this->repository->findById($id);

        self::assertSame('ThinkPad T14 Gen 2', $repair['model']);
        self::assertSame('Lenovo', $repair['manufacturer']);
        self::assertSame(
            'Akku lädt nicht mehr',
            $repair['issue_description']
        );
        self::assertSame('Angenommen', $repair['status']);
        self::assertSame(1, $this->countRepairs());

        $history = $this->historyFor($id);

        self::assertCount(1, $history);
        self::assertSame('created', $history[0]['event_type']);
    }

    public function testUpdateReturnsFalseForMissingRepair(): void
    {
        self::assertFalse(
            $this->repository->update(999, ['model' => 'Irgendein Modell'])
        );
    }

    public function testUpdateRejectsStatusChange(): void
    {
        $id = $this->repository->create($this->validRepair());

        $this->expectException(InvalidArgumentException::class);

        $this->repository->update($id, ['status' => 'Storniert']);
    }

    public function testChangeStatusWritesHistory(): void
    {
        $id = $this->repository->create($this->validRepair());

        $result = $this->repository->changeStatus(
            $id,
            'Diagnose',
            'Gerät geprüft'
        );

        self::assertTrue($result);

        $repair = $this->repository->findById($id);

        self::assertSame('Diagnose', $repair['status']);

        $history = $this->historyFor($id);

        self::assertCount(2, $history);
        self::assertSame('status_changed', $history[1]['event_type']);
        self::assertSame('Angenommen', $history[1]['old_status']);
        self::assertSame('Diagnose', $history[1]['new_status']);
        self::assertSame('Gerät geprüft', $history[1]['note']);
    }

    public function testChangeStatusSameStatusWritesNoHistory(): void
    {
        $id = $this->repository->create($this->validRepair());

        self::assertFalse(
            $this->repository->changeStatus($id, 'Angenommen')
        );

        self::assertCount(1, $this->historyFor($id));
        self::assertSame(
            'Angenommen',
            $this->repository->findById($id)['status']
        );
    }

    public function testChangeStatusReturnsFalseForMissingRepair(): void
    {
        self::assertFalse(
            $this->repository->changeStatus(999, 'Diagnose')
        );
    }

    public function testChangeStatusRejectsUnknownStatus(): void
    {
        $id = $this->repository->create($this->validRepair());

        $this->expectException(InvalidArgumentException::class);

        $this->repository->changeStatus($id, 'Fertig');
    }

    public function testCompletingRepairSetsCompletedAndArchived(): void
    {
        $id = $this->repository->create($this->validRepair());

        self::assertTrue(
            $this->repository->changeStatus($id, 'Abgeschlossen')
        );

        $repair = $this->repository->findById($id);

        self::assertSame('Abgeschlossen', $repair['status']);
        self::assertNotNull($repair['completed_at']);
        self::assertNotNull($repair['archived_at']);

        $events = array_column($this->historyFor($id), 'event_type');

        self::assertSame(
            ['created', 'status_changed', 'archived'],
            $events
        );
    }

    public function testCancellingRepairKeepsRecord(): void
    {
        $id = $this->repository->create($this->validRepair());

        self::assertTrue(
            $this->repository->changeStatus($id, 'Storniert', 'Kunde')
        );

        $repair = $this->repository->findById($id);

        self::assertNotNull($repair);
        self::assertSame('Storniert', $repair['status']);
        self::assertNull($repair['completed_at']);
        self::assertNull($repair['archived_at']);
        self::assertSame(1, $this->countRepairs());

        $events = array_column($this->historyFor($id), 'event_type');

        self::assertSame(['created', 'status_changed'], $events);
    }

    public function testAssignActiveEmployee(): void
    {
        $employeeId = $this->createEmployee('Anna Technikerin');
        $id = $this->repository->create($this->validRepair());

        self::assertTrue(
            $this->repository->assignEmployee(
                $id,
                $employeeId,
                'Spezialistin für Akkus'
            )
        );

        $repair = $this->repository->findById($id);

        self::assertSame(
            $employeeId,
            (int) $repair['assigned_employee_id']
        );

        $history = $this->historyFor($id);

        self::assertCount(2, $history);
        self::assertSame('employee_assigned', $history[1]['event_type']);
        self::assertNull($history[1]['employee_id']);
        self::assertStringContainsString(
            'Anna Technikerin',
            $history[1]['note']
        );
        self::assertStringContainsString(
            'Spezialistin für Akkus',
            $history[1]['note']
        );
    }

    public function testAssignRejectsUnknownEmployee(): void
    {
        $id = $this->repository->create($this->validRepair());

        $this->expectException(InvalidArgumentException::class);

        $this->repository->assignEmployee($id, 999);
    }

    public function testAssignRejectsInactiveEmployee(): void
    {
        $employeeId = $this->createEmployee('Pensioniert', 0);
        $id = $this->repository->create($this->validRepair());

        $this->expectException(InvalidArgumentException::class);

        $this->repository->assignEmployee($id, $employeeId);
    }

    public function testAssignReturnsFalseForMissingRepair(): void
    {
        $employeeId = $this->createEmployee();

        self::assertFalse(
            $this->repository->assignEmployee(999, $employeeId)
        );
    }

    public function testUnassignEmployee(): void
    {
        $employeeId = $this->createEmployee();
        $id = $this->repository->create($this->validRepair());

        $this->repository->assignEmployee($id, $employeeId);

        self::assertTrue($this->repository->assignEmployee($id, null));

        $repair = $this->repository->findById($id);

        self::assertNull($repair['assigned_employee_id']);
        self::assertNull($repair['assigned_employee_name']);

        $history = $this->historyFor($id);

        self::assertSame('employee_assigned', $history[2]['event_type']);
        self::assertStringContainsString(
            'entfernt',
            $history[2]['note']
        );
    }

    public function testAddNoteStoresNoteInHistory(): void
    {
        $id = $this->repository->create($this->validRepair());

        $historyId = $this->repository->addNote(
            $id,
            'Ersatzteil bestellt.'
        );

        self::assertGreaterThan(0, $historyId);

        $history = $this->historyFor($id);

        self::assertCount(2, $history);
        self::assertSame('note_added', $history[1]['event_type']);
        self::assertSame('Ersatzteil bestellt.', $history[1]['note']);
        self::assertNull($history[1]['old_status']);
        self::assertNull($history[1]['new_status']);
    }

    public function testAddNoteRejectsEmptyNote(): void
    {
        $id = $this->repository->create($this->validRepair());

        $this->expectException(InvalidArgumentException::class);

        $this->repository->addNote($id, '   ');
    }

    public function testAddNoteRejectsMissingRepair(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->repository->addNote(999, 'Notiz');
    }

    public function testHistoryFailureRollsBackRepair(): void
    {
        $customerId = $this->createCustomer();

        $this->pdo->exec('DROP TABLE repair_history');

        try {
            $this->repository->create([
                'customer_id' => $customerId,
                'device_type' => 'Laptop',
                'model' => 'ThinkPad T14',
                'issue_description' => 'Akku lädt nicht'
            ]);

            self::fail('Creation without history table must fail.');

        } catch (PDOException $error) {
            self::assertFalse($this->pdo->inTransaction());
        }

        self::assertSame(0, $this->countRepairs());
    }

    public function testSqlInjectionPayloadIsStoredAsData(): void
    {
        $payload = "Laptop'); DROP TABLE repairs; --";

        $id = $this->repository->create(
            $this->validRepair(['model' => $payload])
        );

        $repair = $this->repository->findById($id);

        self::assertSame($payload, $repair['model']);
        self::assertSame(1, $this->countRepairs());
    }

    public function testHistoryIsPreservedAfterLaterChanges(): void
    {
        $id = $this->repository->create($this->validRepair());

        $this->repository->update($id, ['model' => 'ThinkPad T14 Gen 2']);
        $this->repository->changeStatus($id, 'Diagnose', 'Geprüft');
        $this->repository->addNote($id, 'Kunde informiert.');

        $history = $this->historyFor($id);

        self::assertSame(
            ['created', 'status_changed', 'note_added'],
            array_column($history, 'event_type')
        );
        self::assertSame('Angenommen', $history[0]['new_status']);
        self::assertSame('Geprüft', $history[1]['note']);

        $count = (int) $this->pdo
            ->query('SELECT COUNT(*) FROM repair_history')
            ->fetchColumn();

        self::assertSame(3, $count);
    }

    public function testPhysicalDeleteIsNotAvailable(): void
    {
        self::assertFalse(
            method_exists(RepairRepository::class, 'delete')
        );
    }

    public function testUnknownFieldIsRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->repository->create(
            $this->validRepair(['customer_name' => 'Max Mustermann'])
        );
    }

    public function testFindActiveExcludesArchivedAndCancelled(): void
    {
        $activeId = $this->repository->create($this->validRepair());
        $archivedId = $this->repository->create($this->validRepair());
        $cancelledId = $this->repository->create($this->validRepair());

        $this->repository->changeStatus($archivedId, 'Abgeschlossen');
        $this->repository->changeStatus($cancelledId, 'Storniert');

        self::assertSame(
            [$activeId],
            array_map(
                'intval',
                array_column($this->repository->findActive(), 'id')
            )
        );

        self::assertSame(
            [$archivedId],
            array_map(
                'intval',
                array_column($this->repository->findArchived(), 'id')
            )
        );

        self::assertSame(
            [$cancelledId],
            array_map(
                'intval',
                array_column($this->repository->findCancelled(), 'id')
            )
        );
    }

    public function testFindHistoryReturnsEventsOldestFirst(): void
    {
        $id = $this->repository->create($this->validRepair());

        $this->repository->changeStatus($id, 'Diagnose', 'Geprüft');
        $this->repository->addNote($id, 'Kunde informiert.');

        $history = $this->repository->findHistory($id);

        self::assertSame(
            ['created', 'status_changed', 'note_added'],
            array_column($history, 'event_type')
        );

        self::assertSame('Angenommen', $history[1]['old_status']);
        self::assertSame('Diagnose', $history[1]['new_status']);
        self::assertNull($history[0]['employee_name']);
    }

    public function testFindHistoryIncludesEmployeeName(): void
    {
        $employeeId = $this->createEmployee('Anna Technikerin');
        $id = $this->repository->create($this->validRepair());

        $statement = $this->pdo->prepare("
            INSERT INTO repair_history (
                repair_id,
                employee_id,
                event_type,
                note
            )
            VALUES (:repair_id, :employee_id, 'note_added', 'Von Hand erfasst')
        ");
        $statement->execute([
            'repair_id' => $id,
            'employee_id' => $employeeId
        ]);

        $history = $this->repository->findHistory($id);

        self::assertCount(2, $history);
        self::assertSame('Anna Technikerin', $history[1]['employee_name']);
    }

    public function testFindHistoryReturnsEmptyForMissingRepair(): void
    {
        self::assertSame([], $this->repository->findHistory(999));
        self::assertSame([], $this->repository->findHistory(0));
    }
}
