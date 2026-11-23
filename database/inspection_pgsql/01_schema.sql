-- RoadSafe Melaka: Road Inspection database
-- DBMS: PostgreSQL 14+ (Windows)
-- Create the database once first:  CREATE DATABASE roadsafe_inspection;
-- Then run this file while connected to roadsafe_inspection (psql, pgAdmin or DBeaver).
-- Re-running this file drops and recreates every table in this module.
--
-- Columns marked [cross-DB] hold an ID from another member's database.
-- A foreign key cannot point at a table on another server, so those columns
-- have no FOREIGN KEY constraint and the Laravel app checks them instead.

DROP TABLE IF EXISTS CORRECTIVE_ACTION;
DROP TABLE IF EXISTS HAZARD_RECORD;
DROP TABLE IF EXISTS INSPECTION_SCHEDULE;

CREATE TABLE INSPECTION_SCHEDULE (
    schedule_id VARCHAR(20) PRIMARY KEY,
    inspection_date TIMESTAMP NOT NULL,
    location_area VARCHAR(200) NOT NULL,
    status VARCHAR(40) NOT NULL,
    case_id VARCHAR(20),                  -- [cross-DB] ACCIDENT_CASE.case_id (Case DB); NULL for routine inspections
    inspector_id VARCHAR(20),             -- [cross-DB] USERS.user_id (User DB); NULL while a police request waits for an inspector
    request_note VARCHAR(500),            -- why traffic police referred the case, when they did
    requested_by VARCHAR(20),             -- [cross-DB] USERS.user_id (User DB), the officer who referred it
    started_at TIMESTAMP,                 -- when the inspector actually started on site
    completed_at TIMESTAMP,               -- when the inspection was finished

    CONSTRAINT chk_schedule_status
        CHECK (status IN ('Requested', 'Scheduled', 'In Progress', 'Completed', 'Cancelled')),

    CONSTRAINT chk_schedule_inspector
        CHECK (status IN ('Requested', 'Cancelled') OR inspector_id IS NOT NULL),

    CONSTRAINT chk_schedule_times
        CHECK (completed_at IS NULL OR started_at IS NULL OR completed_at >= started_at)
);

CREATE TABLE HAZARD_RECORD (
    hazard_id VARCHAR(20) PRIMARY KEY,
    hazard_type VARCHAR(80) NOT NULL,
    severity_level VARCHAR(40) NOT NULL,
    latitude DECIMAL(10,7) NOT NULL,
    longitude DECIMAL(10,7) NOT NULL,
    image_url VARCHAR(500),
    reported_at TIMESTAMP NOT NULL,
    schedule_id VARCHAR(20) NOT NULL,
    location_description VARCHAR(200),    -- where it is in words, e.g. "Westbound lane, 50 m before the junction"

    CONSTRAINT chk_hazard_severity
        CHECK (severity_level IN ('Low', 'Medium', 'High', 'Critical')),

    CONSTRAINT chk_hazard_latitude
        CHECK (latitude BETWEEN -90 AND 90),

    CONSTRAINT chk_hazard_longitude
        CHECK (longitude BETWEEN -180 AND 180),

    CONSTRAINT fk_hazard_schedule
        FOREIGN KEY (schedule_id)
        REFERENCES INSPECTION_SCHEDULE(schedule_id)
);

CREATE TABLE CORRECTIVE_ACTION (
    action_id VARCHAR(20) PRIMARY KEY,
    action_details VARCHAR(500) NOT NULL,
    assigned_agency VARCHAR(150) NOT NULL,
    action_status VARCHAR(40) NOT NULL,
    completed_at TIMESTAMP,
    hazard_id VARCHAR(20) NOT NULL,
    user_id VARCHAR(20) NOT NULL,         -- [cross-DB] USERS.user_id (User DB), the inspector who raised it
    assigned_to VARCHAR(150),             -- team or contractor doing the work, e.g. "JKR Melaka maintenance team B"
    workers_needed INT,                   -- crew size the repair needs
    start_at TIMESTAMP,                   -- when work started
    due_at TIMESTAMP NOT NULL,            -- deadline from severity: Critical 24 hours, High 3 days, Medium 14 days, Low 30 days

    CONSTRAINT chk_action_status
        CHECK (action_status IN ('Pending', 'In Progress', 'Completed')),

    CONSTRAINT chk_action_completed
        CHECK (action_status <> 'Completed' OR completed_at IS NOT NULL),

    CONSTRAINT chk_action_workers
        CHECK (workers_needed IS NULL OR workers_needed BETWEEN 1 AND 50),

    CONSTRAINT fk_action_hazard
        FOREIGN KEY (hazard_id)
        REFERENCES HAZARD_RECORD(hazard_id)
);

CREATE INDEX idx_schedule_case ON INSPECTION_SCHEDULE (case_id);
CREATE INDEX idx_schedule_inspector ON INSPECTION_SCHEDULE (inspector_id, inspection_date);
CREATE INDEX idx_hazard_schedule ON HAZARD_RECORD (schedule_id);
CREATE INDEX idx_action_hazard ON CORRECTIVE_ACTION (hazard_id);
