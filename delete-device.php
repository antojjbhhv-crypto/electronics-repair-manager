<?php

declare(strict_types=1);

require_once __DIR__ . '/includes/ui.php';

http_response_code(410);
header('Content-Type: text/html; charset=UTF-8');

renderHeader(
    'Löschen nicht möglich',
    'Aufträge werden nicht gelöscht',
    ''
);

?>

    <section class="repairs-section">

        <div class="notice">
            Reparaturaufträge werden nicht mehr gelöscht, damit die
            Geschichte eines Auftrags erhalten bleibt. Ein Auftrag kann
            stattdessen storniert werden.
        </div>

        <div class="form-actions">
            <a href="repairs.php" class="button">
                Zu den Aufträgen
            </a>

            <a href="index.php" class="button-secondary">
                Zur Startseite
            </a>
        </div>

    </section>

<?php renderFooter();
