<?php

declare(strict_types=1);

use App\RepairRepository;

session_start();

require_once __DIR__ . '/vendor/autoload.php';
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/ui.php';

$pageError = null;

$repairs = [];

try {
    $pdo = getDatabaseConnection();

    $repository = new RepairRepository($pdo);

    $repairs = $repository->findAll();

} catch (Throwable $error) {

    error_log($error->getMessage());

    http_response_code(500);

    $pageError = 'Die Daten konnten nicht geladen werden.';
}

$totalRepairs = count($repairs);

$activeRepairs = 0;
$inProgressRepairs = 0;
$waitingForParts = 0;
$readyRepairs = 0;
$completedRepairs = 0;
$cancelledRepairs = 0;

foreach ($repairs as $repair) {

    $status = (string) $repair['status'];
    $isArchived = $repair['archived_at'] !== null;

    if ($status === 'In Bearbeitung') {
        $inProgressRepairs++;
    }

    if ($status === 'Wartet auf Ersatzteile') {
        $waitingForParts++;
    }

    if ($status === 'Abholbereit') {
        $readyRepairs++;
    }

    if ($status === 'Abgeschlossen') {
        $completedRepairs++;
    }

    if ($status === 'Storniert') {
        $cancelledRepairs++;
        continue;
    }

    if (!$isArchived) {
        $activeRepairs++;
    }
}

$recentRepairs = array_slice(
    array_values(array_filter(
        $repairs,
        static fn(array $repair): bool =>
            $repair['archived_at'] === null
            && $repair['status'] !== 'Storniert'
    )),
    0,
    5
);

renderHeader(
    'Werkstatt Manager',
    'Übersicht der Reparaturaufträge',
    'repairs'
);

?>

    <?php if ($pageError !== null): ?>

        <div class="error">
            <?= escapeHtml($pageError) ?>
        </div>

    <?php else: ?>

        <section class="statistics">

            <div class="stat-card">
                <span>Aufträge gesamt</span>
                <strong><?= $totalRepairs ?></strong>
            </div>

            <div class="stat-card">
                <span>Aktiv</span>
                <strong><?= $activeRepairs ?></strong>
            </div>

            <div class="stat-card">
                <span>In Bearbeitung</span>
                <strong><?= $inProgressRepairs ?></strong>
            </div>

            <div class="stat-card">
                <span>Wartet auf Ersatzteile</span>
                <strong><?= $waitingForParts ?></strong>
            </div>

            <div class="stat-card">
                <span>Abholbereit</span>
                <strong><?= $readyRepairs ?></strong>
            </div>

            <div class="stat-card">
                <span>Abgeschlossen</span>
                <strong><?= $completedRepairs ?></strong>
            </div>

            <div class="stat-card">
                <span>Storniert</span>
                <strong><?= $cancelledRepairs ?></strong>
            </div>

        </section>

        <section class="repairs-section">

            <div class="section-heading">
                <h2>Aktuelle Aufträge</h2>

                <div class="actions">
                    <a href="repairs.php" class="button-secondary">
                        Alle Aufträge
                    </a>

                    <a href="add-device.php" class="button">
                        + Auftrag anlegen
                    </a>
                </div>
            </div>

            <?php if ($recentRepairs === []): ?>

                <p class="empty">
                    Zurzeit sind keine aktiven Aufträge vorhanden.
                </p>

            <?php else: ?>

                <div class="table-wrapper">

                    <table class="table-wide">
                        <thead>
                            <tr>
                                <th>Nr.</th>
                                <th>Kunde</th>
                                <th>Gerät</th>
                                <th>Modell</th>
                                <th>Status</th>
                                <th>Eingang</th>
                                <th>Mitarbeiter</th>
                            </tr>
                        </thead>

                        <tbody>

                            <?php foreach ($recentRepairs as $repair): ?>

                                <tr>
                                    <td>
                                        <a href="repair-details.php?id=<?= (int) $repair['id'] ?>">
                                            #<?= (int) $repair['id'] ?>
                                        </a>
                                    </td>

                                    <td>
                                        <?= escapeHtml((string) $repair['customer_name']) ?>
                                    </td>

                                    <td>
                                        <?= escapeHtml((string) $repair['device_type']) ?>
                                    </td>

                                    <td>
                                        <?= escapeHtml((string) $repair['model']) ?>
                                    </td>

                                    <td>
                                        <span class="status <?= statusClass((string) $repair['status']) ?>">
                                            <?= escapeHtml((string) $repair['status']) ?>
                                        </span>
                                    </td>

                                    <td>
                                        <?= escapeHtml(formatDateTime((string) $repair['received_at'])) ?>
                                    </td>

                                    <td>
                                        <?php if ($repair['assigned_employee_name'] === null): ?>
                                            <span class="muted">nicht zugewiesen</span>
                                        <?php else: ?>
                                            <?= escapeHtml((string) $repair['assigned_employee_name']) ?>
                                        <?php endif; ?>
                                    </td>
                                </tr>

                            <?php endforeach; ?>

                        </tbody>
                    </table>

                </div>

            <?php endif; ?>

        </section>

    <?php endif; ?>

<?php renderFooter();
