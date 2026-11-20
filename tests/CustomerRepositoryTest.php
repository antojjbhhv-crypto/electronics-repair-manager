<?php

declare(strict_types=1);

namespace Tests;

use App\CustomerRepository;
use InvalidArgumentException;
use PDO;
use PDOException;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class CustomerRepositoryTest extends TestCase
{
    private PDO $pdo;

    private CustomerRepository $repository;

    private string $databasePath;

    protected function setUp(): void
    {
        parent::setUp();

        $databasePath = tempnam(
            sys_get_temp_dir(),
            'customer_test_'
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

        $this->repository = new CustomerRepository($this->pdo);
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

    public function testCreateStoresCustomer(): void
    {
        $id = $this->repository->create([
            'full_name' => 'Max Mustermann',
            'phone' => '030 123456',
            'email' => 'max@example.com'
        ]);

        self::assertGreaterThan(0, $id);

        $customer = $this->repository->findById($id);

        self::assertNotNull($customer);
        self::assertSame('Max Mustermann', $customer['full_name']);
        self::assertSame('030 123456', $customer['phone']);
        self::assertSame('max@example.com', $customer['email']);
        self::assertNotNull($customer['created_at']);
    }

    public function testCreateStoresNullForEmptyContactData(): void
    {
        $id = $this->repository->create([
            'full_name' => 'Nur Name',
            'phone' => '   ',
            'email' => ''
        ]);

        $customer = $this->repository->findById($id);

        self::assertNull($customer['phone']);
        self::assertNull($customer['email']);
    }

    public function testCreateWithoutContactDataStoresNull(): void
    {
        $id = $this->repository->create([
            'full_name' => 'Ohne Kontakt'
        ]);

        $customer = $this->repository->findById($id);

        self::assertNull($customer['phone']);
        self::assertNull($customer['email']);
    }

    public function testCreateRejectsEmptyName(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->repository->create(['full_name' => '   ']);
    }

    public function testCreateRejectsUnknownField(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->repository->create([
            'full_name' => 'Max Mustermann',
            'city' => 'Berlin'
        ]);
    }

    public function testCreateRejectsInvalidEmail(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->repository->create([
            'full_name' => 'Max Mustermann',
            'email' => 'keine-adresse'
        ]);
    }

    public function testFindByIdReturnsNullForMissingCustomer(): void
    {
        self::assertNull($this->repository->findById(999));
        self::assertNull($this->repository->findById(0));
    }

    public function testFindAllReturnsCustomersSortedByName(): void
    {
        $this->repository->create(['full_name' => 'Zimmer']);
        $this->repository->create(['full_name' => 'Albers']);

        $customers = $this->repository->findAll();

        self::assertCount(2, $customers);
        self::assertSame(
            ['Albers', 'Zimmer'],
            array_column($customers, 'full_name')
        );
    }

    public function testSearchFindsCustomerByNamePhoneAndEmail(): void
    {
        $id = $this->repository->create([
            'full_name' => 'Max Mustermann',
            'phone' => '030 123456',
            'email' => 'max@example.com'
        ]);

        $this->repository->create(['full_name' => 'Erika Beispiel']);

        foreach (['Muster', '123456', 'max@example'] as $query) {
            $results = $this->repository->search($query);

            self::assertCount(1, $results, "Suche: {$query}");
            self::assertSame($id, (int) $results[0]['id']);
        }

        self::assertCount(2, $this->repository->search(''));
    }

    public function testSearchEscapesWildcards(): void
    {
        $this->repository->create(['full_name' => 'Max Mustermann']);

        self::assertSame([], $this->repository->search('%'));
        self::assertSame([], $this->repository->search('_'));
    }

    public function testUpdateChangesCustomerData(): void
    {
        $id = $this->repository->create([
            'full_name' => 'Max Mustermann',
            'phone' => '030 123456'
        ]);

        $result = $this->repository->update($id, [
            'full_name' => 'Max Beispiel',
            'phone' => '',
            'email' => 'max@example.com'
        ]);

        self::assertTrue($result);

        $customer = $this->repository->findById($id);

        self::assertSame('Max Beispiel', $customer['full_name']);
        self::assertNull($customer['phone']);
        self::assertSame('max@example.com', $customer['email']);
    }

    public function testUpdateReturnsFalseForMissingCustomer(): void
    {
        self::assertFalse(
            $this->repository->update(999, ['full_name' => 'Niemand'])
        );
    }

    public function testUpdateRejectsUnknownField(): void
    {
        $id = $this->repository->create(['full_name' => 'Max Mustermann']);

        $this->expectException(InvalidArgumentException::class);

        $this->repository->update($id, ['created_at' => '2020-01-01']);
    }

    public function testSqlInjectionPayloadIsStoredAsData(): void
    {
        $payload = "Mustermann'); DROP TABLE customers; --";

        $id = $this->repository->create(['full_name' => $payload]);

        $customer = $this->repository->findById($id);

        self::assertSame($payload, $customer['full_name']);

        self::assertCount(1, $this->repository->findAll());
    }

    public function testCustomerWithRepairsKeepsReferences(): void
    {
        $customerId = $this->repository->create([
            'full_name' => 'Max Mustermann'
        ]);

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

        $this->repository->update($customerId, ['phone' => '030 1']);

        self::assertSame(
            1,
            (int) $this->pdo
                ->query('SELECT COUNT(*) FROM repairs')
                ->fetchColumn()
        );

        self::assertSame(
            [],
            $this->pdo->query('PRAGMA foreign_key_check')->fetchAll()
        );
    }

    public function testForeignKeysProtectCustomers(): void
    {
        $this->expectException(PDOException::class);

        $this->pdo->exec("
            INSERT INTO repairs (
                customer_id,
                device_type,
                model,
                issue_description
            )
            VALUES (999, 'Laptop', 'ThinkPad T14', 'Akku lädt nicht')
        ");
    }

    public function testPhysicalDeleteIsNotAvailable(): void
    {
        self::assertFalse(
            method_exists(CustomerRepository::class, 'delete')
        );
    }

    public function testDatabaseStaysConsistent(): void
    {
        $this->repository->create([
            'full_name' => 'Max Mustermann',
            'email' => 'max@example.com'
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
