<?php

declare(strict_types=1);

use App\CustomerRepository;
use App\RepairRepository;

session_start();

require_once __DIR__ . '/vendor/autoload.php';
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/ui.php';

$id = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT);

if ($id === false || $id === null || $id < 1) {
    http_response_code(400);
    exit('Ungültige Auftrags-ID.');
}

try {
    $pdo = getDatabaseConnection();

    $repairRepository = new RepairRepository($pdo);
    $customerRepository = new CustomerRepository($pdo);

} catch (Throwable $exception) {

    error_log($exception->getMessage());

    http_response_code(500);
    exit('Der Auftrag konnte nicht geladen werden.');
}

$repair = $repairRepository->findById($id);

if ($repair === null) {
    http_response_code(404);
    exit('Auftrag nicht gefunden.');
}

$isArchived = $repair['archived_at'] !== null;
$isCancelled = $repair['status'] === 'Storniert';
$isReadOnly = $isArchived || $isCancelled;

if (!isset($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$customers = $customerRepository->findAll();

$form = [
    'customer_id' => (string) $repair['customer_id'],
    'device_type' => (string) $repair['device_type'],
    'manufacturer' => (string) ($repair['manufacturer'] ?? ''),
    'model' => (string) $repair['model'],
    'serial_number' => (string) ($repair['serial_number'] ?? ''),
    'issue_description' => (string) $repair['issue_description']
];

$error = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $token = $_POST['csrf_token'] ?? '';

    if (
        !is_string($token) ||
        !hash_equals($_SESSION['csrf_token'], $token)
    ) {
        $error = 'Ungültige Anfrage. Bitte versuchen Sie es erneut.';

    } elseif ($isReadOnly) {

        $error = $isArchived
            ? 'Dieser Auftrag ist archiviert und kann nicht mehr '
                . 'geändert werden.'
            : 'Dieser Auftrag ist storniert und kann nicht mehr '
                . 'geändert werden.';

    } else {

        foreach ($form as $key => $value) {
            $submittedValue = $_POST[$key] ?? '';

            $form[$key] = is_string($submittedValue)
                ? trim($submittedValue)
                : '';
        }

        if ($form['customer_id'] === '') {
            $error = 'Bitte wählen Sie einen Kunden aus.';
        } elseif ($form['device_type'] === '') {
            $error = 'Bitte geben Sie den Gerätetyp an.';
        } elseif ($form['model'] === '') {
            $error = 'Bitte geben Sie das Modell an.';
        } elseif ($form['issue_description'] === '') {
            $error = 'Bitte beschreiben Sie die Fehlerbeschreibung.';
        }

        if ($error === null) {

            try {
                $updated = $repairRepository->update($id, [
                    'customer_id' => $form['customer_id'],
                    'device_type' => $form['device_type'],
                    'manufacturer' => $form['manufacturer'],
                    'model' => $form['model'],
                    'serial_number' => $form['serial_number'],
                    'issue_description' => $form['issue_description']
                ]);

                if (!$updated) {
                    http_response_code(404);
                    exit('Auftrag nicht gefunden.');
                }

                header(
                    'Location: repair-details.php?id=' . $id . '&saved=1',
                    true,
                    303
                );
                exit;

            } catch (InvalidArgumentException $exception) {

                $error = $exception->getMessage();

            } catch (Throwable $exception) {

                error_log($exception->getMessage());

                $error = 'Der Auftrag konnte nicht gespeichert werden.';
            }
        }
    }
}

renderHeader(
    'Auftrag bearbeiten',
    'Auftrag #' . $id,
    'repairs'
);

?>

    <section class="form-section">

        <h2>Auftragsdaten</h2>

        <?php if ($error !== null): ?>
            <div class="error">
                <?= escapeHtml($error) ?>
            </div>
        <?php endif; ?>

        <?php if ($isReadOnly): ?>

            <p class="notice">
                <?php if ($isArchived): ?>
                    Dieser Auftrag ist abgeschlossen und archiviert.
                <?php else: ?>
                    Dieser Auftrag wurde storniert.
                <?php endif; ?>
                Die Daten können nur noch angesehen werden.
            </p>

            <div class="form-actions">
                <a
                    href="repair-details.php?id=<?= (int) $id ?>"
                    class="button"
                >
                    Auftrag ansehen
                </a>

                <?php if ($isArchived): ?>
                    <a href="archive.php" class="button-secondary">
                        Zurück
                    </a>
                <?php else: ?>
                    <a
                        href="repairs.php?status=Storniert"
                        class="button-secondary"
                    >
                        Zurück
                    </a>
                <?php endif; ?>
            </div>

        <?php else: ?>

            <form
                method="POST"
                action="edit-device.php?id=<?= (int) $id ?>"
            >

                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?= escapeHtml($_SESSION['csrf_token']) ?>"
                >

                <div class="form-group">
                    <label for="customer_id">Kunde</label>

                    <select id="customer_id" name="customer_id" required>
                        <?php foreach ($customers as $customer): ?>
                            <option
                                value="<?= (int) $customer['id'] ?>"
                                <?php if (
                                    $form['customer_id']
                                    === (string) $customer['id']
                                ): ?>
                                    selected
                                <?php endif; ?>
                            >
                                <?= escapeHtml((string) $customer['full_name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group">
                    <label for="device_type">Gerätetyp</label>

                    <input
                        type="text"
                        id="device_type"
                        name="device_type"
                        value="<?= escapeHtml($form['device_type']) ?>"
                        maxlength="100"
                        required
                    >
                </div>

                <div class="form-group">
                    <label for="manufacturer">Hersteller</label>

                    <input
                        type="text"
                        id="manufacturer"
                        name="manufacturer"
                        value="<?= escapeHtml($form['manufacturer']) ?>"
                        maxlength="100"
                    >
                </div>

                <div class="form-group">
                    <label for="model">Modell</label>

                    <input
                        type="text"
                        id="model"
                        name="model"
                        value="<?= escapeHtml($form['model']) ?>"
                        maxlength="120"
                        required
                    >
                </div>

                <div class="form-group">
                    <label for="serial_number">Seriennummer</label>

                    <input
                        type="text"
                        id="serial_number"
                        name="serial_number"
                        value="<?= escapeHtml($form['serial_number']) ?>"
                        maxlength="80"
                    >
                </div>

                <div class="form-group">
                    <label for="issue_description">
                        Fehlerbeschreibung
                    </label>

                    <textarea
                        id="issue_description"
                        name="issue_description"
                        rows="4"
                        maxlength="2000"
                        required
                    ><?= escapeHtml($form['issue_description']) ?></textarea>
                </div>

                <div class="form-actions">
                    <button type="submit" class="button">
                        Speichern
                    </button>

                    <a
                        href="repair-details.php?id=<?= (int) $id ?>"
                        class="button-secondary"
                    >
                        Zurück
                    </a>
                </div>

            </form>

        <?php endif; ?>

    </section>

<?php renderFooter();
