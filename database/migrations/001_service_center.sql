-- 1. Customers
CREATE TABLE customers (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    full_name TEXT NOT NULL
        CHECK (length(trim(full_name)) > 0),
    phone TEXT,
    email TEXT,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);

-- 2. Employees
CREATE TABLE employees (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    full_name TEXT NOT NULL
        CHECK (length(trim(full_name)) > 0),
    role TEXT NOT NULL,
    is_active INTEGER NOT NULL DEFAULT 1
        CHECK (is_active IN (0, 1)),
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);

-- 3. Preserve the original repairs table
ALTER TABLE repairs RENAME TO repairs_legacy;

-- 4. New repairs table
CREATE TABLE repairs (
    id INTEGER PRIMARY KEY AUTOINCREMENT,

    customer_id INTEGER NOT NULL,
    assigned_employee_id INTEGER,

    device_type TEXT NOT NULL,
    manufacturer TEXT,
    model TEXT NOT NULL,
    serial_number TEXT,
    issue_description TEXT NOT NULL,

    status TEXT NOT NULL DEFAULT 'Angenommen'
        CHECK (
            status IN (
                'Angenommen',
                'Diagnose',
                'Kostenvoranschlag',
                'Wartet auf Freigabe',
                'In Bearbeitung',
                'Wartet auf Ersatzteile',
                'Abholbereit',
                'Abgeschlossen',
                'Storniert'
            )
        ),

    received_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    completed_at TEXT,
    archived_at TEXT,

    FOREIGN KEY (customer_id)
        REFERENCES customers(id)
        ON DELETE RESTRICT,

    FOREIGN KEY (assigned_employee_id)
        REFERENCES employees(id)
        ON DELETE SET NULL
);

-- 5. Migrate customers.
-- One legacy repair gets one customer record.
INSERT INTO customers (id, full_name)
SELECT id, customer_name
FROM repairs_legacy
ORDER BY id;

-- 6. Migrate repair records.
INSERT INTO repairs (
    id,
    customer_id,
    assigned_employee_id,
    device_type,
    manufacturer,
    model,
    serial_number,
    issue_description,
    status,
    received_at,
    updated_at,
    completed_at,
    archived_at
)
SELECT
    id,
    id,
    NULL,
    device_type,
    NULL,
    model,
    NULL,
    issue_description,
    status,
    received_at,
    CURRENT_TIMESTAMP,
    NULL,
    CASE
        WHEN status = 'Abgeschlossen'
        THEN CURRENT_TIMESTAMP
        ELSE NULL
    END
FROM repairs_legacy
ORDER BY id;

-- 7. Repair history
CREATE TABLE repair_history (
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
                'migration_imported'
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

-- 8. Preserve information about imported records.
INSERT INTO repair_history (
    repair_id,
    employee_id,
    event_type,
    old_status,
    new_status,
    note
)
SELECT
    id,
    NULL,
    'migration_imported',
    NULL,
    status,
    'Auftrag aus der vorherigen Version übernommen. '
        || 'Frühere Statusänderungen wurden nicht gespeichert.'
FROM repairs;

-- 9. Remove the old table after successful copying.
DROP TABLE repairs_legacy;

-- 10. Indexes
CREATE INDEX idx_repairs_customer
    ON repairs(customer_id);

CREATE INDEX idx_repairs_employee
    ON repairs(assigned_employee_id);

CREATE INDEX idx_repairs_status
    ON repairs(status);

CREATE INDEX idx_repairs_received
    ON repairs(received_at);

CREATE INDEX idx_history_repair
    ON repair_history(repair_id);

-- 11. Schema version
PRAGMA user_version = 1;
