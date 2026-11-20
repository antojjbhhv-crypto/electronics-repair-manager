<?php

declare(strict_types=1);

use App\RepairRepository;

session_start();

require_once __DIR__ . '/vendor/autoload.php';
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/ui.php';

const REPAIR_STATUSES = [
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

$statusFilter = isset($_GET['status']) && is_string($_GET['status'])
    ? trim($_GET['status'])
    : '';

if (
    $statusFilter !== ''
    && !in_array($statusFilter, REPAIR_STATUSES, true)
) {
    $statusFilter = '';
}

$search = isset($_GET['q']) && is_string($_GET['q'])
    ? trim($_GET['q'])
    : '';

$pageError = null;
$repairs = [];

try {
    $pdo = getDatabaseConnection();

    $repository = new RepairRepository($pdo);

    if ($statusFilter === 'Storniert') {
        $repairs = $repository->findCancelled();
    } else {
        $repairs = $repository->findActive();

        if ($statusFilter !== '') {
            $repairs = array_values(array_filter(
                $repairs,
                static fn(array $repair): bool =>
                    $repair['status'] === $statusFilter
            ));
        }
    }

    if ($search !== '') {
        $repairs = array_values(array_filter(
            $repairs,
            static function (array $repair) use ($search): bool {
                foreach (
                    ['customer_name', 'device_type', 'model', 'manufacturer']
                    as $field
                ) {
                    $value = (string) ($repair[$field] ?? '');

                    if (
                        $value !== ''
                        && mb_stripos($value, $search) !== false
                    ) {
                        return true;
                    }
                }

                return false;
            }
        ));
    }

} catch (Throwable $error) {

    error_log($error->getMessage());

    http_response_code(500);

    $pageError = 'Die Auftragsliste konnte nicht geladen werden.';
}

$wasCreated = ($_GET['created'] ?? '') === '1';
$wasUpdated = ($_GET['updated'] ?? '') === '1';
$wasCancelled = ($_GET['cancelled'] ?? '') === '1';

renderHeader(
    'Aufträge',
    'Aktive Reparaturaufträge',
    'repairs'
);

?>

    <section class="repairs-section">

        <div class="section-heading">
            <h2>Auftragsliste</h2>

            <a href="add-device.php" class="button">
                + Auftrag anlegen
            </a>
        </div>

        <?php if ($pageError !== null): ?>

            <div class="error">
                <?= escapeHtml($pageError) ?>
            </div>

        <?php else: ?>

            <?php if ($wasCreated): ?>
                <div class="success">
                    Der Auftrag wurde erfolgreich angelegt.
                </div>
            <?php endif; ?>

            <?php if ($wasUpdated): ?>
                <div class="success">
                    Der Auftrag wurde erfolgreich aktualisiert.
                </div>
            <?php endif; ?>

            <?php if ($wasCancelled): ?>
                <div class="success">
                    Der Auftrag wurde storniert.
                </div>
            <?php endif; ?>

            <form method="GET" action="repairs.php" class="filter-bar">

                <div class="form-group">
                    <label for="q">Suche</label>

                    <input
                        type="text"
                        id="q"
                        name="q"
                        value="<?= escapeHtml($search) ?>"
                        maxlength="120"
                        placeholder="Kunde, Gerät oder Modell"
                    >
                </div>

                <div class="form-group">
                    <label for="status">Status</label>

                    <select id="status" name="status">
                        <option value="">Alle aktiven Aufträge</option>

                        <?php foreach (REPAIR_STATUSES as $status): ?>
                            <option
                                value="<?= escapeHtml($status) ?>"
                                <?= $statusFilter === $status ? 'selected' : '' ?>
                            >
                                <?= escapeHtml($status) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-actions">
                    <button type="submit" class="button">
                        Filtern
                    </button>

                    <?php if ($statusFilter !== '' || $search !== ''): ?>
                        <a href="repairs.php" class="button-secondary">
                            Zurücksetzen
                        </a>
                    <?php endif; ?>
                </div>

            </form>

            <?php if ($statusFilter === 'Storniert'): ?>
                <p class="muted">
                    Stornierte Aufträge bleiben erhalten und werden
                    nicht als abgeschlossen gezählt.
                </p>
            <?php endif; ?>

            <?php if ($repairs === []): ?>

                <p class="empty">
                    Keine Aufträge gefunden.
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
                                <th>Zuständig</th>
                                <th>Eingang</th>
                                <th>Aktionen</th>
                            </tr>
                        </thead>

                        <tbody>

                            <?php foreach ($repairs as $repair): ?>

                                <tr>
                                    <td>#<?= (int) $repair['id'] ?></td>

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
                                        <?php if ($repair['assigned_employee_name'] === null): ?>
                                            <span class="muted">nicht zugewiesen</span>
                                        <?php else: ?>
                                            <?= escapeHtml((string) $repair['assigned_employee_name']) ?>
                                        <?php endif; ?>
                                    </td>

                                    <td>
                                        <?= escapeHtml(formatDateTime((string) $repair['received_at'])) ?>
                                    </td>

                                    <td class="actions">
                                        <a
                                            href="repair-details.php?id=<?= (int) $repair['id'] ?>"
                                            class="button-secondary"
                                        >
                                            Ansehen
                                        </a>

                                        <?php if ($repair['archived_at'] === null): ?>
                                            <a
                                                href="edit-device.php?id=<?= (int) $repair['id'] ?>"
                                                class="button"
                                            >
                                                Bearbeiten
                                            </a>
                                        <?php endif; ?>
                                    </td>
                                </tr>

                            <?php endforeach; ?>

                        </tbody>
                    </table>

                </div>

            <?php endif; ?>

        <?php endif; ?>

    </section>

<?php renderFooter();
