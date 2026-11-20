<?php

declare(strict_types=1);

use App\CustomerRepository;

session_start();

require_once __DIR__ . '/vendor/autoload.php';
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/ui.php';


if (!isset($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$form = [
    'full_name' => '',
    'phone' => '',
    'email' => ''
];

$error = null;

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
            $error = 'Bitte geben Sie den Namen des Kunden an.';
        }

        if ($error === null) {

            try {
                $pdo = getDatabaseConnection();

                $repository = new CustomerRepository($pdo);

                $repository->create([
                    'full_name' => $form['full_name'],
                    'phone' => $form['phone'],
                    'email' => $form['email']
                ]);

                header('Location: customers.php?added=1', true, 303);
                exit;

            } catch (InvalidArgumentException $exception) {

                $error = $exception->getMessage();

            } catch (Throwable $exception) {

                error_log($exception->getMessage());

                $error = 'Der Kunde konnte nicht gespeichert werden.';
            }
        }
    }
}

renderHeader(
    'Neuer Kunde',
    'Kundendaten erfassen',
    'customers'
);

?>

    <section class="form-section">

        <h2>Kundendaten</h2>

        <?php if ($error !== null): ?>
            <div class="error">
                <?= escapeHtml($error) ?>
            </div>
        <?php endif; ?>

        <form method="POST" action="add-customer.php">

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
                <label for="phone">Telefon</label>

                <input
                    type="text"
                    id="phone"
                    name="phone"
                    value="<?= escapeHtml($form['phone']) ?>"
                    maxlength="40"
                >
            </div>

            <div class="form-group">
                <label for="email">E-Mail</label>

                <input
                    type="text"
                    id="email"
                    name="email"
                    value="<?= escapeHtml($form['email']) ?>"
                    maxlength="120"
                >
            </div>

            <div class="form-actions">
                <button type="submit" class="button">
                    Speichern
                </button>

                <a href="customers.php" class="button-secondary">
                    Zurück
                </a>
            </div>

        </form>

    </section>

<?php renderFooter();
