<?php

declare(strict_types=1);

use App\EmployeeRepository;

session_start();

require_once __DIR__ . '/vendor/autoload.php';
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/ui.php';


if (!isset($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$pageError = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $token = $_POST['csrf_token'] ?? '';

    if (
        !is_string($token) ||
        !hash_equals($_SESSION['csrf_token'], $token)
    ) {
        http_response_code(403);
        exit('Ungültige Anfrage.');
    }

    $id = filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT);
    $action = $_POST['action'] ?? '';

    if ($id === false || $id === null || $id < 1) {
        http_response_code(400);
        exit('Ungültige Mitarbeiter-ID.');
    }

    try {
        $pdo = getDatabaseConnection();

        $repository = new EmployeeRepository($pdo);

        if ($action === 'deactivate') {
            $repository->deactivate($id);
        } elseif ($action === 'activate') {
            $repository->activate($id);
        } else {
            http_response_code(400);
            exit('Unbekannte Aktion.');
        }

        header('Location: employees.php?saved=1', true, 303);
        exit;

    } catch (Throwable $error) {

        error_log($error->getMessage());

        http_response_code(500);

        $pageError = 'Der Status konnte nicht geändert werden.';
    }
}

$employees = [];

if ($pageError === null) {

    try {
        $pdo = getDatabaseConnection();

        $repository = new EmployeeRepository($pdo);

        $employees = $repository->findAll();

    } catch (Throwable $error) {

        error_log($error->getMessage());

        http_response_code(500);

        $pageError = 'Die Mitarbeiterliste konnte nicht geladen werden.';
    }
}

$wasAdded = ($_GET['added'] ?? '') === '1';
$wasUpdated = ($_GET['updated'] ?? '') === '1';
$wasSaved = ($_GET['saved'] ?? '') === '1';

renderHeader(
    'Mitarbeiter',
    'Team und Verfügbarkeit verwalten',
    'employees'
);

?>

    <section class="repairs-section">

        <div class="section-heading">
            <h2>Mitarbeiterliste</h2>

            <div class="actions">
                <a href="index.php" class="button-secondary">
                    Zurück
                </a>

                <a href="add-employee.php" class="button">
                    + Neuer Mitarbeiter
                </a>
            </div>
        </div>

        <?php if ($pageError !== null): ?>

            <div class="error">
                <?= escapeHtml($pageError) ?>
            </div>

        <?php else: ?>

            <?php if ($wasAdded): ?>
                <div class="success">
                    Der Mitarbeiter wurde erfolgreich gespeichert.
                </div>
            <?php endif; ?>

            <?php if ($wasUpdated): ?>
                <div class="success">
                    Die Mitarbeiterdaten wurden erfolgreich aktualisiert.
                </div>
            <?php endif; ?>

            <?php if ($wasSaved): ?>
                <div class="success">
                    Der Status des Mitarbeiters wurde geändert.
                </div>
            <?php endif; ?>

            <?php if ($employees === []): ?>

                <p class="empty">
                    Noch keine Mitarbeiter vorhanden.
                </p>

            <?php else: ?>

                <div class="table-wrapper">

                    <table>
                        <thead>
                            <tr>
                                <th>Name</th>
                                <th>Rolle</th>
                                <th>Status</th>
                                <th>Im Team seit</th>
                                <th>Aktionen</th>
                            </tr>
                        </thead>

                        <tbody>

                            <?php foreach ($employees as $employee): ?>

                                <?php $isActive = (int) $employee['is_active'] === 1; ?>

                                <tr>
                                    <td>
                                        <?= escapeHtml((string) $employee['full_name']) ?>
                                    </td>

                                    <td>
                                        <?= escapeHtml((string) $employee['role']) ?>
                                    </td>

                                    <td>
                                        <?= $isActive ? 'Aktiv' : 'Inaktiv' ?>
                                    </td>

                                    <td>
                                        <?= escapeHtml((string) $employee['created_at']) ?>
                                    </td>

                                    <td class="actions">

                                        <a
                                            href="edit-employee.php?id=<?= (int) $employee['id'] ?>"
                                            class="button"
                                        >
                                            Bearbeiten
                                        </a>

                                        <form
                                            method="POST"
                                            action="employees.php"
                                            class="inline-form"
                                        >
                                            <input
                                                type="hidden"
                                                name="csrf_token"
                                                value="<?= escapeHtml($_SESSION['csrf_token']) ?>"
                                            >

                                            <input
                                                type="hidden"
                                                name="id"
                                                value="<?= (int) $employee['id'] ?>"
                                            >

                                            <input
                                                type="hidden"
                                                name="action"
                                                value="<?= $isActive ? 'deactivate' : 'activate' ?>"
                                            >

                                            <button type="submit" class="button-secondary">
                                                <?= $isActive ? 'Inaktiv' : 'Aktiv' ?>
                                            </button>
                                        </form>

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
