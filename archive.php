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

    $repairs = $repository->findArchived();

} catch (Throwable $error) {

    error_log($error->getMessage());

    http_response_code(500);

    $pageError = 'Das Archiv konnte nicht geladen werden.';
}

renderHeader(
    'Archiv',
    'Abgeschlossene Aufträge',
    'archive'
);

?>

    <section class="repairs-section">

        <div class="section-heading">
            <h2>Archivierte Aufträge</h2>

            <a href="repairs.php" class="button-secondary">
                Zu den Aufträgen
            </a>
        </div>

        <?php if ($pageError !== null): ?>

            <div class="error">
                <?= escapeHtml($pageError) ?>
            </div>

        <?php elseif ($repairs === []): ?>

            <p class="empty">
                Im Archiv liegen noch keine Aufträge.
            </p>

        <?php else: ?>

            <p class="muted">
                Archivierte Aufträge sind abgeschlossen. Stornierte
                Aufträge werden im Archiv nicht als abgeschlossen geführt.
            </p>

            <div class="table-wrapper">

                <table class="table-wide">
                    <thead>
                        <tr>
                            <th>Nr.</th>
                            <th>Kunde</th>
                            <th>Gerät</th>
                            <th>Modell</th>
                            <th>Status</th>
                            <th>Abgeschlossen</th>
                            <th>Archiviert</th>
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
                                    <?= escapeHtml(formatDateTime(
                                        $repair['completed_at'] === null
                                            ? null
                                            : (string) $repair['completed_at']
                                    )) ?>
                                </td>

                                <td>
                                    <?= escapeHtml(formatDateTime(
                                        $repair['archived_at'] === null
                                            ? null
                                            : (string) $repair['archived_at']
                                    )) ?>
                                </td>

                                <td class="actions">
                                    <a
                                        href="repair-details.php?id=<?= (int) $repair['id'] ?>"
                                        class="button-secondary"
                                    >
                                        Ansehen
                                    </a>
                                </td>
                            </tr>

                        <?php endforeach; ?>

                    </tbody>
                </table>

            </div>

        <?php endif; ?>

    </section>

<?php renderFooter();
