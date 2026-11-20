<?php

declare(strict_types=1);

namespace Tests;

use App\EmployeeRepository;
use InvalidArgumentException;
use PDO;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class EmployeeRepositoryTest extends TestCase
{
    private PDO $pdo;

    private EmployeeRepository $repository;

    private string $databasePath;

    protected function setUp(): void
    {
        parent::setUp();

        $databasePath = tempnam(
            sys_get_temp_dir(),
            'employee_test_'
        );

        if ($databasePath === false) {
            throw new RuntimeException(
                'Could not create temporary database.'
            );
        }

        $this->databasePath = $databasePath;

        $this->pdo = new PDO('sqlite:' . $this->databasePath);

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

        $this->repository = new EmployeeRepository($this->pdo);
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

    private function createCustomer(): int
    {
        $statement = $this->pdo->prepare("
            INSERT INTO customers (full_name)
            VALUES ('Max Mustermann')
        ");
        $statement->execute();

        return (int) $this->pdo->lastInsertId();
    }

    private function createRepair(int $customerId): int
    {
        $statement = $this->pdo->prepare("
            INSERT INTO repairs (
                customer_id,
                device_type,
                model,
                issue_description
            )
            VALUES (:customer_id, 'Laptop', 'ThinkPad T14', 'Akku lädt nicht')
        ");
        $statement->execute(['customer_id' => $customerId]);

        return (int) $this->pdo->lastInsertId();
    }

    public function testCreateStoresEmployeeAsActive(): void
    {
        $id = $this->repository->create([
            'full_name' => 'Anna Musterfrau',
            'role' => 'Technikerin'
        ]);

        self::assertGreaterThan(0, $id);

        $employee = $this->repository->findById($id);

        self::assertSame('Anna Musterfrau', $employee['full_name']);
        self::assertSame('Technikerin', $employee['role']);
        self::assertSame(1, (int) $employee['is_active']);
    }

    public function testCreateAcceptsInactiveFlag(): void
    {
        $id = $this->repository->create([
            'full_name' => 'Beispiel',
            'role' => 'Aushilfe',
            'is_active' => 0
        ]);

        self::assertSame(
            0,
            (int) $this->repository->findById($id)['is_active']
        );
    }

    public function testCreateRejectsEmptyName(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->repository->create([
            'full_name' => '  ',
            'role' => 'Technikerin'
        ]);
    }

    public function testCreateRejectsEmptyRole(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->repository->create([
            'full_name' => 'Anna Musterfrau',
            'role' => ''
        ]);
    }

    public function testCreateRejectsUnknownField(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->repository->create([
            'full_name' => 'Anna Musterfrau',
            'role' => 'Technikerin',
            'salary' => 3000
        ]);
    }

    public function testCreateRejectsInvalidActiveFlag(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->repository->create([
            'full_name' => 'Anna Musterfrau',
            'role' => 'Technikerin',
            'is_active' => 'vielleicht'
        ]);
    }

    public function testFindByIdReturnsNullForMissingEmployee(): void
    {
        self::assertNull($this->repository->findById(999));
        self::assertNull($this->repository->findById(0));
    }

    public function testFindAllReturnsActiveEmployeesFirst(): void
    {
        $this->repository->create([
            'full_name' => 'Zimmer',
            'role' => 'Techniker'
        ]);

        $this->repository->create([
            'full_name' => 'Albers',
            'role' => 'Annahme'
        ]);

        $this->repository->create([
            'full_name' => 'Brandt',
            'role' => 'Aushilfe',
            'is_active' => 0
        ]);

        self::assertSame(
            ['Albers', 'Zimmer', 'Brandt'],
            array_column($this->repository->findAll(), 'full_name')
        );

        self::assertSame(
            ['Albers', 'Zimmer'],
            array_column($this->repository->findActive(), 'full_name')
        );
    }

    public function testUpdateChangesEmployeeData(): void
    {
        $id = $this->repository->create([
            'full_name' => 'Anna Musterfrau',
            'role' => 'Technikerin'
        ]);

        $result = $this->repository->update($id, [
            'full_name' => 'Anna Beispiel',
            'role' => 'Werkstattleitung'
        ]);

        self::assertTrue($result);

        $employee = $this->repository->findById($id);

        self::assertSame('Anna Beispiel', $employee['full_name']);
        self::assertSame('Werkstattleitung', $employee['role']);
    }

    public function testUpdateReturnsFalseForMissingEmployee(): void
    {
        self::assertFalse(
            $this->repository->update(999, ['role' => 'Techniker'])
        );
    }

    public function testDeactivateAndActivateEmployee(): void
    {
        $id = $this->repository->create([
            'full_name' => 'Anna Musterfrau',
            'role' => 'Technikerin'
        ]);

        self::assertTrue($this->repository->deactivate($id));
        self::assertSame(
            0,
            (int) $this->repository->findById($id)['is_active']
        );
        self::assertSame([], $this->repository->findActive());

        self::assertFalse($this->repository->deactivate($id));

        self::assertTrue($this->repository->activate($id));
        self::assertSame(
            1,
            (int) $this->repository->findById($id)['is_active']
        );
        self::assertCount(1, $this->repository->findActive());

        self::assertFalse($this->repository->activate($id));
        self::assertFalse($this->repository->deactivate(999));
        self::assertFalse($this->repository->activate(999));
    }

    public function testDeactivationKeepsRepairAndHistoryReferences(): void
    {
        $customerId = $this->createCustomer();
        $repairId = $this->createRepair($customerId);

        $employeeId = $this->repository->create([
            'full_name' => 'Anna Musterfrau',
            'role' => 'Technikerin'
        ]);

        $this->pdo->exec("
            UPDATE repairs
            SET assigned_employee_id = {$employeeId}
            WHERE id = {$repairId}
        ");

        $statement = $this->pdo->prepare("
            INSERT INTO repair_history (
                repair_id,
                employee_id,
                event_type,
                note
            )
            VALUES (:repair_id, :employee_id, 'note_added', 'Notiz')
        ");
        $statement->execute([
            'repair_id' => $repairId,
            'employee_id' => $employeeId
        ]);

        self::assertTrue($this->repository->deactivate($employeeId));

        self::assertSame(
            $employeeId,
            (int) $this->pdo
                ->query("SELECT assigned_employee_id FROM repairs WHERE id = 1")
                ->fetchColumn()
        );

        self::assertSame(
            $employeeId,
            (int) $this->pdo
                ->query("SELECT employee_id FROM repair_history WHERE id = 1")
                ->fetchColumn()
        );

        self::assertSame(
            [],
            $this->pdo->query('PRAGMA foreign_key_check')->fetchAll()
        );
    }

    public function testSqlInjectionPayloadIsStoredAsData(): void
    {
        $payload = "Techniker'); DROP TABLE employees; --";

        $id = $this->repository->create([
            'full_name' => 'Anna Musterfrau',
            'role' => $payload
        ]);

        self::assertSame(
            $payload,
            $this->repository->findById($id)['role']
        );

        self::assertCount(1, $this->repository->findAll());
    }

    public function testPhysicalDeleteIsNotAvailable(): void
    {
        self::assertFalse(
            method_exists(EmployeeRepository::class, 'delete')
        );
    }

    public function testDatabaseStaysConsistent(): void
    {
        $this->repository->create([
            'full_name' => 'Anna Musterfrau',
            'role' => 'Technikerin'
        ]);

        self::assertSame(
            'ok',
            $this->pdo->query('PRAGMA integrity_check')->fetchColumn()
        );

        self::assertSame(
            [],
            $this->pdo->query('PRAGMA foreign_key_check')->fetchAll()
        );
    }
}
