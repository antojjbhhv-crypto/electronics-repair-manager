<?php

declare(strict_types=1);

use App\CustomerRepository;
use App\EmployeeRepository;
use App\RepairRepository;

require_once __DIR__ . '/vendor/autoload.php';
require_once __DIR__ . '/config/database.php';

$target = $argv[1] ?? __DIR__ . '/database/demo.sqlite';

$workingDatabase = realpath(__DIR__ . '/database/repairs.sqlite');
$targetReal = realpath($target);

if (
    $workingDatabase !== false
    && $targetReal !== false
    && $targetReal === $workingDatabase
) {
    fwrite(
        STDERR,
        "Die Arbeitsdatenbank wird nicht überschrieben.\n"
    );
    exit(1);
}

foreach ([$target, $target . '-wal', $target . '-shm'] as $file) {
    if (is_file($file)) {
        unlink($file);
    }
}

$pdo = getDatabaseConnection($target);

$customers = new CustomerRepository($pdo);
$employees = new EmployeeRepository($pdo);
$repairs = new RepairRepository($pdo);

$sabine = $customers->create([
    'full_name' => 'Sabine Krüger',
    'phone' => '030 444 12 90',
    'email' => 's.krueger@example.com'
]);

$tobias = $customers->create([
    'full_name' => 'Tobias Lehmann',
    'phone' => '0176 55 21 08'
]);

$aylin = $customers->create([
    'full_name' => 'Aylin Demir',
    'email' => 'a.demir@example.com'
]);

$weber = $customers->create([
    'full_name' => 'Familie Weber',
    'phone' => '040 331 27 45'
]);

$jonas = $employees->create([
    'full_name' => 'Jonas Berger',
    'role' => 'Techniker'
]);

$miriam = $employees->create([
    'full_name' => 'Miriam Falk',
    'role' => 'Werkstattleitung'
]);

$peter = $employees->create([
    'full_name' => 'Peter Sommer',
    'role' => 'Aushilfe'
]);

$employees->deactivate($peter);

$laptop = $repairs->create([
    'customer_id' => $sabine,
    'device_type' => 'Laptop',
    'manufacturer' => 'Lenovo',
    'model' => 'ThinkPad T14 Gen 2',
    'serial_number' => 'PF3XK21',
    'issue_description' => 'Akku lädt nicht mehr vollständig.'
]);

$repairs->assignEmployee($laptop, $jonas, 'Erstprüfung übernommen.');
$repairs->addNote($laptop, 'Kunde bringt das Netzteil am Montag mit.');

$smartphone = $repairs->create([
    'customer_id' => $tobias,
    'device_type' => 'Smartphone',
    'manufacturer' => 'Samsung',
    'model' => 'Galaxy S22',
    'issue_description' => 'Display gesprungen, Touch reagiert unregelmäßig.'
]);

$repairs->assignEmployee($smartphone, $miriam);
$repairs->changeStatus($smartphone, 'Diagnose', 'Displayschaden bestätigt.');

$monitor = $repairs->create([
    'customer_id' => $aylin,
    'device_type' => 'Monitor',
    'manufacturer' => 'Dell',
    'model' => 'UltraSharp U2720Q',
    'issue_description' => 'Bild flackert in den ersten Minuten.'
]);

$repairs->assignEmployee($monitor, $jonas);
$repairs->changeStatus($monitor, 'Diagnose', 'Netzteil defekt.');
$repairs->changeStatus($monitor, 'In Bearbeitung', 'Reparatur begonnen.');
$repairs->changeStatus(
    $monitor,
    'Wartet auf Ersatzteile',
    'Netzteil bestellt.'
);

$printer = $repairs->create([
    'customer_id' => $weber,
    'device_type' => 'Drucker',
    'manufacturer' => 'Brother',
    'model' => 'MFC-L3750CDW',
    'issue_description' => 'Papierstau im Zufuhrfach.'
]);

$repairs->changeStatus($printer, 'Diagnose', 'Papierstau bestätigt.');
$repairs->changeStatus($printer, 'In Bearbeitung', 'Gerät wird gereinigt.');
$repairs->changeStatus($printer, 'Abholbereit', 'Gerät ist gereinigt.');

$macbook = $repairs->create([
    'customer_id' => $sabine,
    'device_type' => 'Laptop',
    'manufacturer' => 'Apple',
    'model' => 'MacBook Air M1',
    'issue_description' => 'Mehrere Tasten reagieren nicht.'
]);

$repairs->assignEmployee($macbook, $miriam);
$repairs->changeStatus($macbook, 'Diagnose', 'Tastaturdefekt bestätigt.');
$repairs->changeStatus($macbook, 'Kostenvoranschlag', 'Kosten aufgestellt.');
$repairs->changeStatus($macbook, 'Wartet auf Freigabe', 'Kunde informiert.');
$repairs->changeStatus($macbook, 'In Bearbeitung', 'Kunde hat freigegeben.');
$repairs->changeStatus($macbook, 'Abholbereit', 'Tastatur ersetzt.');
$repairs->changeStatus(
    $macbook,
    'Abgeschlossen',
    'Tastatur ersetzt und Gerät geprüft.'
);

$tablet = $repairs->create([
    'customer_id' => $tobias,
    'device_type' => 'Tablet',
    'manufacturer' => 'Lenovo',
    'model' => 'Tab P11',
    'issue_description' => 'Gerät lässt sich nicht mehr einschalten.'
]);

$repairs->changeStatus(
    $tablet,
    'Storniert',
    'Kunde hat den Auftrag zurückgezogen.'
);

$shift = static function (int $repairId, int $days) use ($pdo): void {
    $offset = "-{$days} days";

    $repairUpdate = $pdo->prepare("
        UPDATE repairs
        SET
            received_at = datetime('now', :offset),
            updated_at = datetime('now', :offset)
        WHERE id = :id
    ");

    $repairUpdate->execute([
        'offset' => $offset,
        'id' => $repairId
    ]);

    $historyUpdate = $pdo->prepare("
        UPDATE repair_history
        SET created_at = datetime('now', :offset)
        WHERE repair_id = :id
    ");

    $historyUpdate->execute([
        'offset' => $offset,
        'id' => $repairId
    ]);
};

$shift($smartphone, 1);
$shift($monitor, 3);
$shift($printer, 5);
$shift($macbook, 9);
$shift($tablet, 12);

$archiveUpdate = $pdo->prepare("
    UPDATE repairs
    SET
        completed_at = datetime('now', '-2 days'),
        archived_at = datetime('now', '-2 days')
    WHERE id = :id
");

$archiveUpdate->execute(['id' => $macbook]);

$counts = [];

foreach (['customers', 'employees', 'repairs', 'repair_history'] as $table) {
    $counts[$table] = (int) $pdo
        ->query("SELECT COUNT(*) FROM {$table}")
        ->fetchColumn();
}

echo 'Demo-Datenbank erstellt: ' . $target . PHP_EOL;
echo 'Kunden: ' . $counts['customers'] . PHP_EOL;
echo 'Mitarbeiter: ' . $counts['employees'] . PHP_EOL;
echo 'Aufträge: ' . $counts['repairs'] . PHP_EOL;
echo 'Verlaufseinträge: ' . $counts['repair_history'] . PHP_EOL;
