# Werkstatt Manager

Eine kleine Webanwendung zur Verwaltung von Reparaturaufträgen in einem
Elektronik-Servicecenter.

Das Projekt entstand als selbstständiges Lernprojekt, um meine Kenntnisse in
PHP, SQL, relationalen Datenbanken und automatisierten Tests zu vertiefen. Es
bildet den Arbeitsalltag einer kleinen Werkstatt ab: Gerät annehmen, Kunden
zuordnen, Status verfolgen und jeden Schritt nachvollziehbar dokumentieren.

> **Nur für den lokalen Einsatz gedacht.** Die Anwendung hat keine
> Benutzeranmeldung, keine Rollen und keine Zugriffskontrolle. CSRF-Token
> schützen Formulare, ersetzen aber keine Authentifizierung. Nicht direkt im
> Internet veröffentlichen; für eine Freigabe außerhalb des eigenen Rechners
> wäre zuerst eine vollständige Anmeldung mit Rechteprüfung nötig.

## Funktionen

- Übersicht mit Kennzahlen zu allen Aufträgen (gesamte Anzahl, aktiv, in
  Bearbeitung, wartet auf Ersatzteile, abholbereit, abgeschlossen, storniert)
- Auftragsliste mit Suche und Statusfilter
- Auftragsdetails mit Gerätedaten, Kunde, zugewiesenem Mitarbeiter und Verlauf
- Statuswechsel nur entlang einer fest definierten Statuskette; unerlaubte
  oder rückwärts gerichtete Wechsel lehnt das Repository ab
- Zuweisung eines verantwortlichen Mitarbeiters
- Notizen zu einem Auftrag
- automatischer Verlaufseintrag bei jeder Änderung (angelegt, Status geändert,
  Notiz, Mitarbeiter zugewiesen, archiviert, Auftragsdaten geändert)
- neue Aufträge starten immer im Status `Angenommen`
- Archivierte und stornierte Aufträge sind auf Repository-Ebene unveränderlich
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
│   ├── schema.sql            Schema Version 2
│   ├── migrations/           Migration von der alten Tabellenstruktur (001)
│   │                         und Erweiterung um details_changed (002)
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

Erlaubte Statusübergänge (im Code als Tabelle hinterlegt):

| Von | Nach |
|---|---|
| `Angenommen` | `Diagnose`, `Storniert` |
| `Diagnose` | `Kostenvoranschlag`, `In Bearbeitung`, `Wartet auf Ersatzteile`, `Storniert` |
| `Kostenvoranschlag` | `Wartet auf Freigabe`, `Storniert` |
| `Wartet auf Freigabe` | `Kostenvoranschlag`, `In Bearbeitung`, `Storniert` |
| `In Bearbeitung` | `Wartet auf Ersatzteile`, `Abholbereit`, `Abgeschlossen`, `Storniert` |
| `Wartet auf Ersatzteile` | `In Bearbeitung`, `Abholbereit`, `Abgeschlossen`, `Storniert` |
| `Abholbereit` | `Abgeschlossen`, `Storniert` |
| `Abgeschlossen` | keine (Endstatus, archiviert) |
| `Storniert` | keine (Endstatus) |

Die Oberfläche bietet nur die jeweils erlaubten nächsten Status an;
maßgeblich ist die Prüfung im Repository. Ein Statuswechsel verwendet ein
bedingtes `UPDATE ... WHERE id = :id AND status = :old_status AND archived_at
IS NULL` und bricht mit einem Fehler ab, wenn sich der Auftrag
zwischenzeitlich geändert hat. Ungültige Übergänge, etwa `Storniert → In
Bearbeitung` oder `Abgeschlossen → Angenommen`, werden mit
`InvalidArgumentException` abgelehnt.

Aufträge werden nie gelöscht. Ein abgeschlossener Auftrag bekommt
`completed_at` und `archived_at` und wandert ins Archiv; ein stornierter
Auftrag bleibt mit dem Status `Storniert` erhalten. `delete-device.php`
antwortet deshalb nur noch mit HTTP 410. Archivierte und stornierte Aufträge
sind nicht nur in der Oberfläche gesperrt: `update()`, `addNote()`,
`assignEmployee()` und `changeStatus()` lehnen Änderungen an archivierten
Aufträgen ab; `update()`, `addNote()` und `assignEmployee()` lehnen außerdem
Änderungen an stornierten Aufträgen ab. Neue Aufträge können nur mit dem
Status `Angenommen` angelegt werden. Jede tatsächliche Änderung der
Auftragsdaten schreibt ein Ereignis `details_changed` mit den alten und neuen
Werten in `repair_history`.

Die Fremdschlüsselprüfung wird bei jeder Verbindung eingeschaltet und
anschließend geprüft. Die Schemaversion steht in `PRAGMA user_version`
(aktuell Version 2).

### Erste Schritte mit der Datenbank

Fehlt die Datenbankdatei, legt die Anwendung beim ersten Aufruf automatisch
das aktuelle Schema (Version 2) an. Eine Datenbank mit Version 1 (ohne
Ereignistyp `details_changed`) wird beim Öffnen in einer Transaktion auf
Version 2 erweitert; vorhandene Verlaufseinträge bleiben erhalten. Eine
vorhandene Datenbank mit alter Struktur (Version 0) wird **nicht**
automatisch umgebaut, sondern mit einem Hinweis abgelehnt. Für diesen Fall
gibt es `migrate.php`: Es prüft die alte Struktur, übernimmt alle Datensätze,
kontrolliert die Anzahl der Aufträge sowie `PRAGMA foreign_key_check` und
arbeitet in einer Transaktion.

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
26 Verlaufseinträgen.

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

Der Workflow `.github/workflows/tests.yml` führt dieselben Schritte auf GitHub
Actions aus: PHP 8.4 mit `pdo_sqlite`, `sqlite3` und `mbstring`,
`composer install` und `php vendor/bin/phpunit`.

Aktueller Stand: 82 Tests mit 279 Zusicherungen, alle grün. Geprüft werden
unter anderem:

- Anlegen, Lesen und Aktualisieren von Aufträgen, Kunden und Mitarbeitern
- Validierung der Eingaben und Ablehnung unbekannter Felder
- Anlegen nur mit Startstatus `Angenommen`
- Statuswechsel inklusive `completed_at`, `archived_at` und Verlaufseintrag
- erlaubte Statusübergänge, Endstatus und Ablehnung unerlaubter Wechsel
- Verlaufseintrag `details_changed` bei Änderungen der Auftragsdaten
- Unveränderlichkeit archivierter und stornierter Aufträge im Repository
- Rollback bei Fehlern innerhalb einer Transaktion und bei bedingten Updates
- Zuweisung von Mitarbeitern, auch von deaktivierten
- automatische Schema-Initialisierung, Migration von Version 1 auf 2,
  Ablehnung alter Datenbanken ohne Migration, erzwungene Fremdschlüsselprüfung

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

## Persönliche Einordnung

### Welches Problem ich gelöst habe

In einer kleinen Werkstatt gehen Aufträge, Geräte, Kunden und Mitarbeiter
schnell durcheinander. Ich wollte eine Anwendung, die den Arbeitsablauf
abbildet: Gerät annehmen, Kunden zuordnen, Status verfolgen, Notizen
festhalten und jede Änderung nachvollziehbar dokumentieren. Wichtig war mir,
dass Aufträge nicht verschwinden: abgeschlossene Aufträge wandern ins Archiv,
stornierte bleiben mit Status und Verlauf erhalten.

### Welche Lösung ich gewählt habe

Ich habe bewusst auf ein Framework verzichtet und die Anwendung mit PHP 8.4,
PDO und SQLite gebaut. Der Datenzugriff liegt in Repository-Klassen, die
Statuskette ist fest definiert, Statuswechsel und Verlaufseintrag laufen in
einer Transaktion. Formulare sind durch CSRF-Token und POST geschützt, die
Ausgabe wird escaped. PHPUnit prüft Repositories und Datenbankverhalten; der
GitHub-Actions-Workflow führt dieselben Schritte mit PHP 8.4 und den nötigen
SQLite-Erweiterungen aus.

### Was schwierig war

- SQLite schaltet Fremdschlüssel standardmäßig aus. Ohne `PRAGMA
  foreign_keys = ON` und eine anschließende Prüfung hätten die
  `ON DELETE RESTRICT`-Regeln nichts bewirkt.
- Die alte Datenbank musste migriert werden, obwohl SQLite Spalten nicht
  einfach per `ALTER TABLE` ändert. Die Lösung war: alte Tabelle umbenennen,
  neue anlegen, Daten kopieren, alte entfernen, alles in einer Transaktion.
- Die alte Version hatte keinen Verlauf. Statt frühere Statuswechsel zu
  erfinden, erzeugt die Migration ein ehrliches Ereignis
  `migration_imported` mit dem Hinweis, dass ältere Änderungen nicht
  aufgezeichnet wurden.
- Der Status ließ sich über die allgemeine `update()`-Methode umgehen. Jetzt
  lehnt `update()` das Feld `status` ab; Änderungen laufen ausschließlich über
  `changeStatus()`.
- Die Suche behandelte `%` und `_` als Platzhalter. Ohne Escaping hätte eine
  Eingabe wie `%` alle Datensätze zurückgegeben.
- PDO über SQLite kennt keine verschachtelten Transaktionen; die
  Repository-Methode muss eine bereits offene Transaktion wiederverwenden.

### Was noch nicht geklappt hat

- Es gibt keine Authentifizierung und keine Rollen. Jeder mit Zugriff auf die
  Anwendung kann alle Aufträge bearbeiten; das ist für ein Lernprojekt
  akzeptabel, aber nicht für den produktiven Einsatz.
- Ohne Framework gibt es keinen Router und keine ORM. Das macht die
  Zusammenhänge sichtbar, bedeutet aber auch mehr manuellen Code.
- SQLite serialisiert Schreibzugriffe. Für eine kleine Werkstatt reicht das,
  für viele gleichzeitige Benutzer wäre eine Server-Datenbank nötig.
- Ein Deployment-, Backup- und Restore-Konzept für den produktiven Betrieb
  fehlt noch.
- Der CI-Workflow ist vorbereitet und lokal grün; der erste Lauf auf GitHub
  Actions steht nach dem Push noch aus.

## Hintergrund

Das Projekt ist bewusst ohne Framework umgesetzt, damit die einzelnen
Zusammenhänge sichtbar bleiben: SQL von Hand, PDO mit vorbereiteten
Anweisungen, Repository-Klassen für den Datenzugriff und PHPUnit für die
Absicherung. Die Oberfläche nutzt ein gemeinsames Layout in `includes/ui.php`,
damit Kopfbereich, Navigation und Fußbereich auf allen Seiten gleich
funktionieren.

Eine Demo-Anleitung mit Ablauf und Selbsttest: [`DEMO.md`](DEMO.md).
