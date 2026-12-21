-- Werkstatt Manager, schema version 2
-- Mirrors the structure produced by
-- database/migrations/001_service_center.sql and 002_details_changed_event.sql

CREATE TABLE customers (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    full_name TEXT NOT NULL
        CHECK (length(trim(full_name)) > 0),
    phone TEXT,
    email TEXT,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE employees (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    full_name TEXT NOT NULL
        CHECK (length(trim(full_name)) > 0),
    role TEXT NOT NULL,
    is_active INTEGER NOT NULL DEFAULT 1
        CHECK (is_active IN (0, 1)),
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);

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

PRAGMA user_version = 2;
