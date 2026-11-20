<?php

declare(strict_types=1);

use App\EmployeeRepository;

session_start();

require_once __DIR__ . '/vendor/autoload.php';
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/ui.php';


$id = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT);

if ($id === false || $id === null || $id < 1) {
    http_response_code(400);
    exit('Ungültige Mitarbeiter-ID.');
}

try {
    $pdo = getDatabaseConnection();

    $repository = new EmployeeRepository($pdo);

} catch (Throwable $error) {

    error_log($error->getMessage());

    http_response_code(500);
    exit('Die Mitarbeiterdaten konnten nicht geladen werden.');
}

$employee = $repository->findById($id);

if ($employee === null) {
    http_response_code(404);
    exit('Mitarbeiter nicht gefunden.');
}

$form = [
    'full_name' => (string) $employee['full_name'],
    'role' => (string) $employee['role']
];

$error = null;

if (!isset($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $token = $_POST['csrf_token'] ?? '';

    if (
        !is_string($token) ||
        !hash_equals($_SESSION['csrf_token'], $token)
    ) {
        $error = 'Ungültige Anfrage. Bitte versuchen Sie es erneut.';

    } else {

        foreach ($form as $key => $value) {
            $submittedValue = $_POST[$key] ?? '';

            $form[$key] = is_string($submittedValue)
                ? trim($submittedValue)
                : '';
        }

        if ($form['full_name'] === '') {
            $error = 'Bitte geben Sie den Namen des Mitarbeiters an.';
        } elseif ($form['role'] === '') {
            $error = 'Bitte geben Sie die Rolle des Mitarbeiters an.';
        }

        if ($error === null) {

            try {
                $updated = $repository->update($id, [
                    'full_name' => $form['full_name'],
                    'role' => $form['role']
                ]);

                if (!$updated) {
                    http_response_code(404);
                    exit('Mitarbeiter nicht gefunden.');
                }

                header('Location: employees.php?updated=1', true, 303);
                exit;

            } catch (InvalidArgumentException $exception) {

                $error = $exception->getMessage();

            } catch (Throwable $exception) {

                error_log($exception->getMessage());

                $error = 'Die Mitarbeiterdaten konnten nicht gespeichert werden.';
            }
        }
    }
}

renderHeader(
    'Mitarbeiter bearbeiten',
    'Mitarbeiterdaten aktualisieren',
    'employees'
);

?>

    <section class="form-section">

        <h2>Mitarbeiterdaten</h2>

        <?php if ($error !== null): ?>
            <div class="error">
                <?= escapeHtml($error) ?>
            </div>
        <?php endif; ?>

        <form method="POST" action="edit-employee.php?id=<?= (int) $id ?>">

            <input
                type="hidden"
                name="csrf_token"
                value="<?= escapeHtml($_SESSION['csrf_token']) ?>"
            >

            <div class="form-group">
                <label for="full_name">Name</label>

                <input
                    type="text"
                    id="full_name"
                    name="full_name"
                    value="<?= escapeHtml($form['full_name']) ?>"
                    maxlength="120"
                    required
                >
            </div>

            <div class="form-group">
                <label for="role">Rolle</label>

                <input
                    type="text"
                    id="role"
                    name="role"
                    value="<?= escapeHtml($form['role']) ?>"
                    maxlength="80"
                    required
                >
            </div>

            <div class="form-group">
                <label>Status</label>

                <p>
                    <?= (int) $employee['is_active'] === 1
                        ? 'Aktiv'
                        : 'Inaktiv' ?>
                </p>
            </div>

            <div class="form-actions">
                <button type="submit" class="button">
                    Speichern
                </button>

                <a href="employees.php" class="button-secondary">
                    Zurück
                </a>
            </div>

        </form>

    </section>

<?php renderFooter();
