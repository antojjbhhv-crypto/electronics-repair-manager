# Werkstatt Manager

Eine kleine Webanwendung zur Verwaltung von Reparaturaufträgen in einem
Elektronik-Servicecenter.

Das Projekt entstand als selbstständiges Lernprojekt, um meine Kenntnisse in
PHP, SQL, relationalen Datenbanken und automatisierten Tests zu vertiefen. Es
bildet den Arbeitsalltag einer kleinen Werkstatt ab: Gerät annehmen, Kunden
zuordnen, Status verfolgen und jeden Schritt nachvollziehbar dokumentieren.

## Funktionen

- Übersicht mit Kennzahlen zu allen Aufträgen (gesamte Anzahl, aktiv, in
  Bearbeitung, wartet auf Ersatzteile, abholbereit, abgeschlossen, storniert)
- Auftragsliste mit Suche und Statusfilter
- Auftragsdetails mit Gerätedaten, Kunde, zugewiesenem Mitarbeiter und Verlauf
- Statuswechsel über eine fest definierte Statuskette
- Zuweisung eines verantwortlichen Mitarbeiters
- Notizen zu einem Auftrag
- automatischer Verlaufseintrag bei jeder Änderung (angelegt, Status geändert,
  Notiz, Mitarbeiter zugewiesen, archiviert)
- Archiv für abgeschlossene Aufträge
- Stornieren statt Löschen: Aufträge bleiben dauerhaft erhalten
- Kundenverwaltung mit Suche
- Mitarbeiterverwaltung mit Aktivieren und Deaktivieren
- responsive Oberfläche für Desktop, Tablet und Smartphone

## Technologien

- PHP 8.4 (PDO, `declare(strict_types=1)`)
- SQLite als Datei-Datenbank
- PHPUnit 13
- HTML5 und CSS ohne Framework oder Build-Schritt
- Composer mit PSR-4-Autoloading (`App\` → `includes/`)

## Projektstruktur

```
electronics-repair-manager/
├── index.php                 Übersicht mit Kennzahlen und aktuellen Aufträgen
├── repairs.php               Auftragsliste mit Suche und Filter
├── repair-details.php        Auftragsdetails, Statuswechsel, Verlauf
├── add-device.php            Neuen Auftrag anlegen
├── edit-device.php           Gerätedaten bearbeiten
├── cancel-repair.php         Auftrag stornieren
├── delete-device.php         bewusst deaktiviert (410 Gone)
├── archive.php               Archivierte Aufträge
├── customers.php             Kundenliste mit Suche
├── add-customer.php          Kunden anlegen
├── edit-customer.php         Kunden bearbeiten
├── employees.php             Mitarbeiterliste
├── add-employee.php          Mitarbeiter anlegen
├── edit-employee.php         Mitarbeiter bearbeiten
├── migrate.php               Migration einer alten Datenbank
├── seed-demo.php             Demo-Datenbank erzeugen
├── assets/style.css          Stylesheet
├── config/database.php       Verbindung, Schema-Version, Initialisierung
├── database/
│   ├── schema.sql            Schema Version 1
│   ├── migrations/           Migration von der alten Tabellenstruktur
│   └── legacy_v0_schema.sql  Nachbau des alten Schemas für Tests
├── includes/
│   ├── RepairRepository.php  Datenzugriff für Aufträge und Verlauf
│   ├── CustomerRepository.php
│   ├── EmployeeRepository.php
│   └── ui.php                gemeinsames Layout und Hilfsfunktionen
├── tests/                    PHPUnit-Tests der Repositories und der Datenbank
└── screenshots/              Bilder für diese README
```

## Datenbank

Vier Tabellen mit Fremdschlüsseln und `ON DELETE RESTRICT`:

- `customers` (Kunden)
- `employees` (Mitarbeiter, aktiv oder deaktiviert)
- `repairs` (Aufträge, jeweils mit genau einem Kunden und optional einem
  verantwortlichen Mitarbeiter)
- `repair_history` (lückenloser Verlauf je Auftrag)

Der Status eines Auftrags ist per `CHECK` auf neun Werte begrenzt:
`Angenommen`, `Diagnose`, `Kostenvoranschlag`, `Wartet auf Freigabe`,
`In Bearbeitung`, `Wartet auf Ersatzteile`, `Abholbereit`, `Abgeschlossen`,
`Storniert`.

Aufträge werden nie gelöscht. Ein abgeschlossener Auftrag bekommt
`completed_at` und `archived_at` und wandert ins Archiv; ein stornierter
Auftrag bleibt mit dem Status `Storniert` erhalten. `delete-device.php`
antwortet deshalb nur noch mit HTTP 410.

Die Fremdschlüsselprüfung wird bei jeder Verbindung eingeschaltet und
anschließend geprüft. Die Schemaversion steht in `PRAGMA user_version`.

### Erste Schritte mit der Datenbank

Fehlt die Datenbankdatei, legt die Anwendung beim ersten Aufruf automatisch
das aktuelle Schema (Version 1) an. Eine vorhandene Datenbank mit alter
Struktur wird **nicht** automatisch umgebaut, sondern mit einem Hinweis
abgelehnt. Für diesen Fall gibt es `migrate.php`: Es prüft die alte Struktur,
übernimmt alle Datensätze, kontrolliert die Anzahl der Aufträge sowie
`PRAGMA foreign_key_check` und arbeitet in einer Transaktion.

```bash
php migrate.php database/repairs.sqlite
```

Vor einer Migration sollte die Datenbankdatei kopiert werden.

## Demo-Daten

`seed-demo.php` erzeugt eine eigene Datenbank mit frei erfundenen Daten
(Kunden, Mitarbeiter, sechs Aufträge in unterschiedlichen Status, kompletter
Verlauf). Die vorhandene Arbeitsdatenbank wird dabei nicht angefasst; das
Skript bricht ab, wenn es auf sie zeigen würde.

```bash
php seed-demo.php
```

Ergebnis: `database/demo.sqlite` mit 4 Kunden, 3 Mitarbeitern, 6 Aufträgen und
17 Verlaufseinträgen.

## Installation und Start

Voraussetzungen: PHP 8.4 mit den Erweiterungen `pdo_sqlite` und `mbstring`
sowie Composer.

```bash
composer install
php seed-demo.php
php -S localhost:8000
```

Danach ist die Anwendung unter `http://localhost:8000` erreichbar. Soll die
Demo-Datenbank angezeigt werden, wird sie als Arbeitsdatenbank verwendet:

```bash
cp database/demo.sqlite database/repairs.sqlite
```

Unter Windows entsprechend `copy database\demo.sqlite database\repairs.sqlite`.

## Tests

```bash
php vendor/bin/phpunit
```

Aktueller Stand: 70 Tests mit 196 Zusicherungen, alle grün. Geprüft werden
unter anderem:

- Anlegen, Lesen und Aktualisieren von Aufträgen, Kunden und Mitarbeitern
- Validierung der Eingaben und Ablehnung unbekannter Felder
- Statuswechsel inklusive `completed_at`, `archived_at` und Verlaufseintrag
- Rollback bei Fehlern innerhalb einer Transaktion
- Zuweisung von Mitarbeitern, auch von deaktivierten
- automatische Schema-Initialisierung, Ablehnung alter Datenbanken ohne
  Migration, erzwungene Fremdschlüsselprüfung

Die Tests laufen gegen temporäre SQLite-Dateien und fassen keine echten Daten
an.

## Screenshots

Übersicht:

![Übersicht](screenshots/index-1366.png)

Auftragsliste mit Filter:

![Auftragsliste](screenshots/repairs-1366.png)

Auftragsdetails mit Verlauf:

![Auftragsdetails](screenshots/details-1366.png)

Kundenliste:

![Kundenliste](screenshots/customers-1366.png)

Mitarbeiterliste:

![Mitarbeiterliste](screenshots/employees-1366.png)

Archiv:

![Archiv](screenshots/archive-1366.png)

Neuer Auftrag:

![Neuer Auftrag](screenshots/add-device-1366.png)

Mobile Ansicht:

<p>
  <img src="screenshots/index-390.png" alt="Übersicht mobil" width="260">
  <img src="screenshots/details-390.png" alt="Auftragsdetails mobil" width="260">
</p>

## Hintergrund

Das Projekt ist bewusst ohne Framework umgesetzt, damit die einzelnen
Zusammenhänge sichtbar bleiben: SQL von Hand, PDO mit vorbereiteten
Anweisungen, Repository-Klassen für den Datenzugriff und PHPUnit für die
Absicherung. Die Oberfläche nutzt ein gemeinsames Layout in `includes/ui.php`,
damit Kopfbereich, Navigation und Fußbereich auf allen Seiten gleich
funktionieren.
