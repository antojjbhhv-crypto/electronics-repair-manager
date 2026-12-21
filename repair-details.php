<?php

declare(strict_types=1);

use App\EmployeeRepository;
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

const EVENT_LABELS = [
    'created' => 'Auftrag angelegt',
    'status_changed' => 'Status geändert',
    'note_added' => 'Notiz hinzugefügt',
    'employee_assigned' => 'Mitarbeiterzuweisung',
    'archived' => 'Archiviert',
    'migration_imported' => 'Aus früherer Version übernommen',
    'details_changed' => 'Auftragsdaten geändert'
];

$id = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT);

if ($id === false || $id === null || $id < 1) {
    http_response_code(400);
    exit('Ungültige Auftrags-ID.');
}

try {
    $pdo = getDatabaseConnection();

    $repairs = new RepairRepository($pdo);
    $employees = new EmployeeRepository($pdo);

} catch (Throwable $error) {

    error_log($error->getMessage());

    http_response_code(500);
    exit('Der Auftrag konnte nicht geladen werden.');
}

$repair = $repairs->findById($id);

if ($repair === null) {
    http_response_code(404);
    exit('Auftrag nicht gefunden.');
}

$isArchived = $repair['archived_at'] !== null;
$isCancelled = $repair['status'] === 'Storniert';
$isReadOnly = $isArchived || $isCancelled;
$nextStatuses = $isReadOnly
    ? []
    : RepairRepository::allowedNextStatuses((string) $repair['status']);

if (!isset($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$error = null;
$notice = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $token = $_POST['csrf_token'] ?? '';

    if (
        !is_string($token) ||
        !hash_equals($_SESSION['csrf_token'], $token)
    ) {
        http_response_code(403);
        exit('Ungültige Anfrage.');
    }

    $action = $_POST['action'] ?? '';

    if (!is_string($action)) {
        http_response_code(400);
        exit('Unbekannte Aktion.');
    }

    if ($isReadOnly) {
        $error = $isArchived
            ? 'Dieser Auftrag ist archiviert und kann nicht mehr '
                . 'geändert werden.'
            : 'Dieser Auftrag ist storniert und kann nicht mehr '
                . 'geändert werden.';
    } elseif ($action === 'status') {

        $newStatus = $_POST['new_status'] ?? '';
        $note = $_POST['note'] ?? '';

        if (!is_string($newStatus) || !is_string($note)) {
            http_response_code(400);
            exit('Ungültige Eingabe.');
        }

        try {
            $repairs->changeStatus(
                $id,
                $newStatus,
                $note === '' ? null : $note
            );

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

            $error = 'Der Status konnte nicht geändert werden.';
        }

    } elseif ($action === 'assign') {

        $employeeId = $_POST['employee_id'] ?? '';
        $note = $_POST['note'] ?? '';

        if (!is_string($employeeId) || !is_string($note)) {
            http_response_code(400);
            exit('Ungültige Eingabe.');
        }

        try {
            $employeeId = trim($employeeId);

            if ($employeeId === '') {
                $employeeId = null;
            } else {
                $employeeId = filter_var(
                    $employeeId,
                    FILTER_VALIDATE_INT
                );

                if ($employeeId === false || $employeeId < 1) {
                    throw new InvalidArgumentException(
                        'Ungültige Mitarbeiter-ID.'
                    );
                }
            }

            $repairs->assignEmployee(
                $id,
                $employeeId,
                $note === '' ? null : $note
            );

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

            $error = 'Die Zuweisung konnte nicht gespeichert werden.';
        }

    } elseif ($action === 'note') {

        $note = $_POST['note'] ?? '';

        if (!is_string($note)) {
            http_response_code(400);
            exit('Ungültige Eingabe.');
        }

        try {
            $repairs->addNote($id, $note);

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

            $error = 'Die Notiz konnte nicht gespeichert werden.';
        }

    } else {
        http_response_code(400);
        exit('Unbekannte Aktion.');
    }
}

$history = $repairs->findHistory($id);
$activeEmployees = $employees->findActive();

$assignedEmployee = null;

if ($repair['assigned_employee_id'] !== null) {
    $assignedEmployee = $employees->findById(
        (int) $repair['assigned_employee_id']
    );
}

$wasSaved = ($_GET['saved'] ?? '') === '1';

renderHeader(
    'Auftrag #' . $id,
    $repair['customer_name'] . ' · ' . $repair['device_type'],
    'repairs'
);

?>

    <?php if ($error !== null): ?>
        <div class="error">
            <?= escapeHtml($error) ?>
        </div>
    <?php endif; ?>

    <?php if ($wasSaved): ?>
        <div class="success">
            Die Änderung wurde gespeichert.
        </div>
    <?php endif; ?>

    <?php if ($isReadOnly): ?>
        <div class="notice">
            <?php if ($isArchived): ?>
                Dieser Auftrag ist abgeschlossen und archiviert.
            <?php else: ?>
                Dieser Auftrag wurde storniert.
            <?php endif; ?>
            Die Daten können nur noch angesehen werden.
        </div>
    <?php endif; ?>

    <section class="repairs-section">

        <div class="section-heading">
            <h2>Auftragsdaten</h2>

            <div class="actions">
                <a href="repairs.php" class="button-secondary">
                    Zurück
                </a>

                <?php if (!$isReadOnly): ?>
                    <a
                        href="edit-device.php?id=<?= (int) $id ?>"
                        class="button"
                    >
                        Auftrag bearbeiten
                    </a>
                <?php endif; ?>
            </div>
        </div>

        <div class="table-wrapper">

            <table class="details-table">
                <tbody>
                    <tr>
                        <th>Status</th>
                        <td>
                            <span class="status <?= statusClass((string) $repair['status']) ?>">
                                <?= escapeHtml((string) $repair['status']) ?>
                            </span>
                        </td>
                    </tr>

                    <tr>
                        <th>Kunde</th>
                        <td>
                            <?= escapeHtml((string) $repair['customer_name']) ?>
                        </td>
                    </tr>

                    <tr>
                        <th>Gerätetyp</th>
                        <td>
                            <?= escapeHtml((string) $repair['device_type']) ?>
                        </td>
                    </tr>

                    <tr>
                        <th>Hersteller</th>
                        <td>
                            <?php if (
                                $repair['manufacturer'] === null
                                || $repair['manufacturer'] === ''
                            ): ?>
                                <span class="muted">nicht angegeben</span>
                            <?php else: ?>
                                <?= escapeHtml((string) $repair['manufacturer']) ?>
                            <?php endif; ?>
                        </td>
                    </tr>

                    <tr>
                        <th>Modell</th>
                        <td>
                            <?= escapeHtml((string) $repair['model']) ?>
                        </td>
                    </tr>

                    <tr>
                        <th>Seriennummer</th>
                        <td>
                            <?php if (
                                $repair['serial_number'] === null
                                || $repair['serial_number'] === ''
                            ): ?>
                                <span class="muted">nicht angegeben</span>
                            <?php else: ?>
                                <?= escapeHtml((string) $repair['serial_number']) ?>
                            <?php endif; ?>
                        </td>
                    </tr>

                    <tr>
                        <th>Fehlerbeschreibung</th>
                        <td>
                            <?= nl2br(escapeHtml((string) $repair['issue_description'])) ?>
                        </td>
                    </tr>

                    <tr>
                        <th>Eingang</th>
                        <td>
                            <?= escapeHtml(formatDateTime((string) $repair['received_at'])) ?>
                        </td>
                    </tr>

                    <tr>
                        <th>Zuletzt geändert</th>
                        <td>
                            <?= escapeHtml(formatDateTime((string) $repair['updated_at'])) ?>
                        </td>
                    </tr>

                    <tr>
                        <th>Zuständiger Mitarbeiter</th>
                        <td>
                            <?php if ($assignedEmployee === null): ?>
                                <span class="muted">
                                    nicht zugewiesen
                                </span>
                            <?php else: ?>
                                <?= escapeHtml((string) $assignedEmployee['full_name']) ?>

                                <?php if ((int) $assignedEmployee['is_active'] !== 1): ?>
                                    <span class="muted">(Inaktiv)</span>
                                <?php endif; ?>
                            <?php endif; ?>
                        </td>
                    </tr>

                    <?php if ($repair['completed_at'] !== null): ?>
                        <tr>
                            <th>Abgeschlossen am</th>
                            <td>
                                <?= escapeHtml(formatDateTime((string) $repair['completed_at'])) ?>
                            </td>
                        </tr>
                    <?php endif; ?>

                    <?php if ($repair['archived_at'] !== null): ?>
                        <tr>
                            <th>Archiviert am</th>
                            <td>
                                <?= escapeHtml(formatDateTime((string) $repair['archived_at'])) ?>
                            </td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>

        </div>

    </section>

    <?php if (!$isReadOnly): ?>

        <section class="repairs-section">

            <h2>Status ändern</h2>

            <?php if ($nextStatuses === []): ?>

                <p class="notice">
                    Dieser Auftrag hat einen Endstatus erreicht und kann
                    nicht weiter geändert werden.
                </p>

            <?php else: ?>

                <form
                    method="POST"
                    action="repair-details.php?id=<?= (int) $id ?>"
                    class="stacked-form"
                    data-status-form
                >

                    <input
                        type="hidden"
                        name="csrf_token"
                        value="<?= escapeHtml($_SESSION['csrf_token']) ?>"
                    >

                    <input type="hidden" name="action" value="status">

                    <div class="form-group">
                        <label for="new_status">Neuer Status</label>

                        <select id="new_status" name="new_status">
                            <?php foreach ($nextStatuses as $status): ?>
                                <option value="<?= escapeHtml($status) ?>">
                                    <?= escapeHtml($status) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="form-group">
                        <label for="status_note">
                            Notiz zur Statusänderung (optional)
                        </label>

                        <input
                            type="text"
                            id="status_note"
                            name="note"
                            maxlength="300"
                        >
                    </div>

                    <div class="form-actions">
                        <button type="submit" class="button">
                            Status ändern
                        </button>
                    </div>

                </form>

                <?php if ($repair['status'] !== 'Storniert'): ?>
                    <form
                        method="POST"
                        action="cancel-repair.php"
                        class="inline-form"
                        data-confirm="Auftrag wirklich stornieren?"
                    >
                        <input
                            type="hidden"
                            name="csrf_token"
                            value="<?= escapeHtml($_SESSION['csrf_token']) ?>"
                        >

                        <input
                            type="hidden"
                            name="id"
                            value="<?= (int) $id ?>"
                        >

                        <button type="submit" class="button-danger">
                            Auftrag stornieren
                        </button>
                    </form>
                <?php endif; ?>

            <?php endif; ?>

        </section>

        <section class="repairs-section">

            <h2>Mitarbeiter zuweisen</h2>

            <form
                method="POST"
                action="repair-details.php?id=<?= (int) $id ?>"
                class="stacked-form"
            >

                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?= escapeHtml($_SESSION['csrf_token']) ?>"
                >

                <input type="hidden" name="action" value="assign">

                <div class="form-group">
                    <label for="employee_id">Mitarbeiter</label>

                    <select id="employee_id" name="employee_id">
                        <option value="">Nicht zugewiesen</option>

                        <?php foreach ($activeEmployees as $employee): ?>
                            <option
                                value="<?= (int) $employee['id'] ?>"
                                <?php if (
                                    (int) $repair['assigned_employee_id']
                                    === (int) $employee['id']
                                ): ?>
                                    selected
                                <?php endif; ?>
                            >
                                <?= escapeHtml((string) $employee['full_name']) ?>
                                (<?= escapeHtml((string) $employee['role']) ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group">
                    <label for="assign_note">Notiz (optional)</label>

                    <input
                        type="text"
                        id="assign_note"
                        name="note"
                        maxlength="300"
                    >
                </div>

                <div class="form-actions">
                    <button type="submit" class="button">
                        Mitarbeiter zuweisen
                    </button>
                </div>

            </form>

        </section>

        <section class="repairs-section">

            <h2>Notiz hinzufügen</h2>

            <form
                method="POST"
                action="repair-details.php?id=<?= (int) $id ?>"
                class="stacked-form"
            >

                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?= escapeHtml($_SESSION['csrf_token']) ?>"
                >

                <input type="hidden" name="action" value="note">

                <div class="form-group">
                    <label for="note">Notiz</label>

                    <textarea
                        id="note"
                        name="note"
                        rows="3"
                        maxlength="2000"
                        required
                    ></textarea>
                </div>

                <div class="form-actions">
                    <button type="submit" class="button">
                        Notiz speichern
                    </button>
                </div>

            </form>

        </section>

    <?php endif; ?>

    <section class="repairs-section">

        <h2>Verlauf</h2>

        <?php if ($history === []): ?>

            <p class="empty">
                Für diesen Auftrag gibt es noch keine Einträge.
            </p>

        <?php else: ?>

            <ol class="timeline">

                <?php foreach ($history as $event): ?>

                    <?php
                    $eventType = (string) $event['event_type'];

                    $timelineClass = match ($eventType) {
                        'status_changed' => 'is-status',
                        'note_added' => 'is-note',
                        'archived' => 'is-done',
                        default => ''
                    };
                    ?>

                    <li class="timeline-item <?= $timelineClass ?>">

                        <div class="timeline-top">

                            <span class="event-tag <?= eventClass($eventType) ?>">
                                <?= escapeHtml(
                                    EVENT_LABELS[$eventType] ?? $eventType
                                ) ?>
                            </span>

                            <time class="timeline-time">
                                <?= escapeHtml(formatDateTime(
                                    (string) $event['created_at']
                                )) ?>
                            </time>

                        </div>

                        <?php if (
                            $event['old_status'] !== null
                            || $event['new_status'] !== null
                        ): ?>
                            <p class="timeline-meta">
                                <?php if ($event['old_status'] !== null): ?>
                                    <?= escapeHtml(
                                        (string) $event['old_status']
                                    ) ?>
                                    →
                                <?php endif; ?>

                                <?= escapeHtml(
                                    (string) ($event['new_status'] ?? '')
                                ) ?>
                            </p>
                        <?php endif; ?>

                        <?php if (
                            $event['note'] !== null
                            && $event['note'] !== ''
                        ): ?>
                            <p class="timeline-note">
                                <?= escapeHtml((string) $event['note']) ?>
                            </p>
                        <?php endif; ?>

                        <?php if ($event['employee_name'] !== null): ?>
                            <p class="timeline-meta">
                                <?= escapeHtml(
                                    (string) $event['employee_name']
                                ) ?>
                            </p>
                        <?php endif; ?>

                    </li>

                <?php endforeach; ?>

            </ol>

        <?php endif; ?>

    </section>

<?php renderFooter();
