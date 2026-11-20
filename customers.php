<?php

declare(strict_types=1);

use App\CustomerRepository;

session_start();

require_once __DIR__ . '/vendor/autoload.php';
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/ui.php';


$search = isset($_GET['q']) && is_string($_GET['q'])
    ? trim($_GET['q'])
    : '';

$pageError = null;
$customers = [];

try {
    $pdo = getDatabaseConnection();

    $repository = new CustomerRepository($pdo);

    $customers = $search === ''
        ? $repository->findAll()
        : $repository->search($search);

} catch (Throwable $error) {

    error_log($error->getMessage());

    http_response_code(500);

    $pageError = 'Die Kundenliste konnte nicht geladen werden.';
}

$wasAdded = ($_GET['added'] ?? '') === '1';
$wasUpdated = ($_GET['updated'] ?? '') === '1';

renderHeader(
    'Kunden',
    'Kundendaten verwalten',
    'customers'
);

?>

    <section class="repairs-section">

        <div class="section-heading">
            <h2>Kundenliste</h2>

            <div class="actions">
                <a href="index.php" class="button-secondary">
                    Zurück
                </a>

                <a href="add-customer.php" class="button">
                    + Neuer Kunde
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
                    Der Kunde wurde erfolgreich gespeichert.
                </div>
            <?php endif; ?>

            <?php if ($wasUpdated): ?>
                <div class="success">
                    Die Kundendaten wurden erfolgreich aktualisiert.
                </div>
            <?php endif; ?>

            <form method="GET" action="customers.php" class="form-group">
                <label for="q">Kunde suchen</label>

                <div class="actions">
                    <input
                        type="text"
                        id="q"
                        name="q"
                        value="<?= escapeHtml($search) ?>"
                        maxlength="120"
                        placeholder="Name, Telefon oder E-Mail"
                    >

                    <button type="submit" class="button">
                        Suchen
                    </button>

                    <?php if ($search !== ''): ?>
                        <a href="customers.php" class="button-secondary">
                            Zurücksetzen
                        </a>
                    <?php endif; ?>
                </div>
            </form>

            <?php if ($customers === []): ?>

                <p class="empty">
                    <?php if ($search !== ''): ?>
                        Keine Kunden zu dieser Suche gefunden.
                    <?php else: ?>
                        Noch keine Kunden vorhanden.
                    <?php endif; ?>
                </p>

            <?php else: ?>

                <div class="table-wrapper">

                    <table>
                        <thead>
                            <tr>
                                <th>Name</th>
                                <th>Telefon</th>
                                <th>E-Mail</th>
                                <th>Kunde seit</th>
                                <th>Aktionen</th>
                            </tr>
                        </thead>

                        <tbody>

                            <?php foreach ($customers as $customer): ?>

                                <tr>
                                    <td>
                                        <?= escapeHtml((string) $customer['full_name']) ?>
                                    </td>

                                    <td>
                                        <?= escapeHtml((string) ($customer['phone'] ?? '')) ?>
                                    </td>

                                    <td>
                                        <?= escapeHtml((string) ($customer['email'] ?? '')) ?>
                                    </td>

                                    <td>
                                        <?= escapeHtml((string) $customer['created_at']) ?>
                                    </td>

                                    <td class="actions">
                                        <a
                                            href="edit-customer.php?id=<?= (int) $customer['id'] ?>"
                                            class="button"
                                        >
                                            Bearbeiten
                                        </a>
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
