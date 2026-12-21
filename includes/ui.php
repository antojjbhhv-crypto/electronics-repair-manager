<?php

declare(strict_types=1);

function escapeHtml(string $value): string
{
    return htmlspecialchars(
        $value,
        ENT_QUOTES | ENT_SUBSTITUTE,
        'UTF-8'
    );
}

function formatDateTime(?string $value): string
{
    if ($value === null || $value === '') {
        return '';
    }

    $timestamp = strtotime($value);

    if ($timestamp === false) {
        return $value;
    }

    return date('d.m.Y', $timestamp)
        . "\u{00A0}"
        . date('H:i', $timestamp);
}

function statusClass(string $status): string
{
    return match ($status) {
        'Angenommen' => 'status-new',
        'Diagnose',
        'Kostenvoranschlag',
        'Wartet auf Freigabe',
        'In Bearbeitung' => 'status-progress',
        'Wartet auf Ersatzteile' => 'status-waiting',
        'Abholbereit' => 'status-ready',
        'Abgeschlossen' => 'status-done',
        'Storniert' => 'status-cancelled',
        default => 'status-new'
    };
}

function eventClass(string $eventType): string
{
    return match ($eventType) {
        'created' => 'event-created',
        'status_changed' => 'event-status',
        'note_added' => 'event-note',
        'employee_assigned' => 'event-assign',
        'archived' => 'event-archive',
        'migration_imported' => 'event-import',
        'details_changed' => 'event-status',
        default => 'event-note'
    };
}

function renderNavigation(string $active): string
{
    $items = [
        'repairs' => ['repairs.php', 'Aufträge'],
        'customers' => ['customers.php', 'Kunden'],
        'employees' => ['employees.php', 'Mitarbeiter'],
        'archive' => ['archive.php', 'Archiv']
    ];

    $html = '<nav class="navigation" aria-label="Hauptnavigation">';

    foreach ($items as $key => [$url, $label]) {
        $class = $key === $active
            ? 'navigation-link navigation-link-active'
            : 'navigation-link';

        if ($key === $active) {
            $html .= '<a href="' . $url . '" class="' . $class
                . '" aria-current="page">' . $label . '</a>';
        } else {
            $html .= '<a href="' . $url . '" class="' . $class . '">'
                . $label . '</a>';
        }
    }

    $html .= '</nav>';

    return $html;
}

function renderHeader(
    string $title,
    string $subtitle,
    string $active
): void {
    ?>

<!DOCTYPE html>
<html lang="de">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title><?= escapeHtml($title) ?> · Werkstatt Manager</title>

    <link rel="stylesheet" href="assets/style.css">
</head>

<body>

<header class="app-header">
    <div class="container app-header-inner">

        <a href="index.php" class="brand">
            <span class="brand-mark">WM</span>

            <span class="brand-text">
                <strong>Werkstatt Manager</strong>
                <small>Elektronik-Servicecenter</small>
            </span>
        </a>

        <?= renderNavigation($active) ?>

    </div>
</header>

<main class="container">

    <div class="page-head">
        <h1><?= escapeHtml($title) ?></h1>

        <?php if ($subtitle !== ''): ?>
            <p class="page-subtitle"><?= escapeHtml($subtitle) ?></p>
        <?php endif; ?>
    </div>

    <?php
}

function renderFooter(): void
{
    ?>

</main>

<footer class="app-footer">
    <div class="container">
        <p>Werkstatt Manager · Interne Anwendung für Reparaturaufträge</p>
    </div>
</footer>

<script src="assets/app.js" defer></script>

</body>
</html>

    <?php
}
