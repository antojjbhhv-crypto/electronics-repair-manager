<?php

declare(strict_types=1);

use App\CustomerRepository;
use App\RepairRepository;

session_start();

require_once __DIR__ . '/vendor/autoload.php';
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/ui.php';

if (!isset($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$form = [
    'customer_id' => '',
    'device_type' => '',
    'manufacturer' => '',
    'model' => '',
    'serial_number' => '',
    'issue_description' => ''
];

$error = null;
$customers = [];

try {
    $pdo = getDatabaseConnection();

    $customerRepository = new CustomerRepository($pdo);
    $repairRepository = new RepairRepository($pdo);

    $customers = $customerRepository->findAll();

} catch (Throwable $exception) {

    error_log($exception->getMessage());

    http_response_code(500);

    $error = 'Die Kundendaten konnten nicht geladen werden.';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $error === null) {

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
                $repairId = $repairRepository->create([
                    'customer_id' => $form['customer_id'],
                    'device_type' => $form['device_type'],
                    'manufacturer' => $form['manufacturer'],
                    'model' => $form['model'],
                    'serial_number' => $form['serial_number'],
                    'issue_description' => $form['issue_description']
                ]);

                header(
                    'Location: repair-details.php?id='
                    . $repairId
                    . '&created=1',
                    true,
                    303
                );
                exit;

            } catch (InvalidArgumentException $exception) {

                $error = $exception->getMessage();

            } catch (Throwable $exception) {

                error_log($exception->getMessage());

                $error = 'Der Auftrag konnte nicht angelegt werden.';
            }
        }
    }
}

renderHeader(
    'Auftrag anlegen',
    'Neuen Reparaturauftrag erfassen',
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

        <?php if ($customers === []): ?>

            <p class="empty">
                Es sind noch keine Kunden vorhanden. Legen Sie zuerst
                einen Kunden an.
            </p>

            <div class="form-actions">
                <a href="add-customer.php" class="button">
                    Neuen Kunden anlegen
                </a>

                <a href="repairs.php" class="button-secondary">
                    Zurück
                </a>
            </div>

        <?php else: ?>

            <form method="POST" action="add-device.php">

                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?= escapeHtml($_SESSION['csrf_token']) ?>"
                >

                <div class="form-group">
                    <label for="customer_id">Kunde</label>

                    <select id="customer_id" name="customer_id" required>
                        <option value="">Bitte wählen</option>

                        <?php foreach ($customers as $customer): ?>
                            <option
                                value="<?= (int) $customer['id'] ?>"
                                <?= $form['customer_id'] === (string) $customer['id'] ? 'selected' : '' ?>
                            >
                                <?= escapeHtml((string) $customer['full_name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>

                    <p class="muted">
                        <a href="add-customer.php">Neuen Kunden anlegen</a>
                    </p>
                </div>

                <div class="form-group">
                    <label for="device_type">Gerätetyp</label>

                    <input
                        type="text"
                        id="device_type"
                        name="device_type"
                        value="<?= escapeHtml($form['device_type']) ?>"
                        maxlength="100"
                        placeholder="z. B. Laptop, Smartphone, Monitor"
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

                <p class="muted">
                    Neue Aufträge starten mit dem Status „Angenommen“.
                    Ein Mitarbeiter kann später im Auftrag zugewiesen werden.
                </p>

                <div class="form-actions">
                    <button type="submit" class="button">
                        Speichern
                    </button>

                    <a href="repairs.php" class="button-secondary">
                        Zurück
                    </a>
                </div>

            </form>

        <?php endif; ?>

    </section>

<?php renderFooter();
