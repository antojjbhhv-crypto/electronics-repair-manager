-- Werkstatt Manager, migration from schema version 1 to version 2.
-- Adds the event type "details_changed" for edits of repair master data.

CREATE TABLE repair_history_v2 (
    id INTEGER PRIMARY KEY AUTOINCREMENT,

    repair_id INTEGER NOT NULL,
    employee_id INTEGER,

    event_type TEXT NOT NULL
        CHECK (
            event_type IN (
                'created',
                'status_changed',
                'note_added',
                'employee_assigned',
                'archived',
                'migration_imported',
                'details_changed'
            )
        ),

    old_status TEXT,
    new_status TEXT,
    note TEXT,

    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,

    FOREIGN KEY (repair_id)
        REFERENCES repairs(id)
        ON DELETE RESTRICT,

    FOREIGN KEY (employee_id)
        REFERENCES employees(id)
        ON DELETE SET NULL
);

INSERT INTO repair_history_v2 (
    id,
    repair_id,
    employee_id,
    event_type,
    old_status,
    new_status,
    note,
    created_at
)
SELECT
    id,
    repair_id,
    employee_id,
    event_type,
    old_status,
    new_status,
    note,
    created_at
FROM repair_history
ORDER BY id;

DROP TABLE repair_history;

ALTER TABLE repair_history_v2 RENAME TO repair_history;

CREATE INDEX idx_history_repair
    ON repair_history(repair_id);

PRAGMA user_version = 2;
