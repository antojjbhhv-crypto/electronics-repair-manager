-- Legacy schema, version 0 (single table "repairs").
-- Used only by RepairRepositoryTest until RepairRepository is
-- migrated to the version 1 schema.

CREATE TABLE IF NOT EXISTS repairs (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    customer_name TEXT NOT NULL,
    device_type TEXT NOT NULL,
    model TEXT NOT NULL,
    issue_description TEXT NOT NULL,
    status TEXT NOT NULL DEFAULT 'Angenommen'
        CHECK (
            status IN (
                'Angenommen',
                'In Bearbeitung',
                'Wartet auf Ersatzteile',
                'Abgeschlossen'
            )
        ),
    received_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
