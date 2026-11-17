-- RoadSafe Melaka: Accident Case Management database
-- DBMS: MySQL 8 / MariaDB 10.4+ (Exabytes hosting), Windows client
-- Run inside the database you created in cPanel (phpMyAdmin > SQL tab, or DBeaver).
-- Re-running this file drops and recreates every table in this module.
--
-- Columns marked [cross-DB] hold an ID from another member's database.
-- They cannot be real foreign keys across servers, so the Laravel app checks them.

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;
DROP TABLE IF EXISTS hotspot_prediction;
DROP TABLE IF EXISTS case_statement;
DROP TABLE IF EXISTS involved_person;
DROP TABLE IF EXISTS involved_vehicle;
DROP TABLE IF EXISTS case_evidence;
DROP TABLE IF EXISTS investigation_log;
DROP TABLE IF EXISTS case_assignment;
DROP TABLE IF EXISTS accident_case;
DROP TABLE IF EXISTS person_role_lookup;
DROP TABLE IF EXISTS injury_status_lookup;
DROP TABLE IF EXISTS legal_status_lookup;
DROP TABLE IF EXISTS vehicle_type_lookup;
DROP TABLE IF EXISTS case_evidence_type_lookup;
DROP TABLE IF EXISTS case_status_lookup;
SET FOREIGN_KEY_CHECKS = 1;

-- Lookup tables --------------------------------------------------------------

CREATE TABLE case_status_lookup (
    case_status_id    INT AUTO_INCREMENT PRIMARY KEY,
    case_status_name  VARCHAR(50) NOT NULL UNIQUE
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4;

CREATE TABLE case_evidence_type_lookup (
    evidence_type_id  INT AUTO_INCREMENT PRIMARY KEY,
    type_name         VARCHAR(50) NOT NULL UNIQUE
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4;

CREATE TABLE vehicle_type_lookup (
    vehicle_type_id    INT AUTO_INCREMENT PRIMARY KEY,
    vehicle_type_name  VARCHAR(50) NOT NULL UNIQUE
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4;

CREATE TABLE legal_status_lookup (
    legal_status_id    INT AUTO_INCREMENT PRIMARY KEY,
    legal_status_name  VARCHAR(50) NOT NULL UNIQUE
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4;

CREATE TABLE injury_status_lookup (
    injury_status_id    INT AUTO_INCREMENT PRIMARY KEY,
    injury_status_name  VARCHAR(50) NOT NULL UNIQUE
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4;

CREATE TABLE person_role_lookup (
    person_role_id  INT AUTO_INCREMENT PRIMARY KEY,
    role_name       VARCHAR(50) NOT NULL UNIQUE
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4;

-- Core case tables -----------------------------------------------------------

CREATE TABLE accident_case (
    case_id         INT AUTO_INCREMENT PRIMARY KEY,
    case_name       VARCHAR(200) NOT NULL,
    created_date    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_date    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    closed_date     DATETIME     NULL,
    location_id     INT          NOT NULL,   -- [cross-DB] accident_location.location_id (Report DB, SQL Server)
    case_status_id  INT          NOT NULL,
    CONSTRAINT fk_case_status FOREIGN KEY (case_status_id) REFERENCES case_status_lookup (case_status_id)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4;

CREATE TABLE case_assignment (
    case_assignment_id  INT AUTO_INCREMENT PRIMARY KEY,
    role_in_case        VARCHAR(50) NOT NULL,
    assigned_date       DATETIME    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    assignment_status   VARCHAR(20) NOT NULL DEFAULT 'Active',
    officer_id          INT         NOT NULL,   -- [cross-DB] users.user_id (User DB)
    case_id             INT         NOT NULL,
    CONSTRAINT chk_assignment_status CHECK (assignment_status IN ('Active', 'Completed', 'Reassigned')),
    CONSTRAINT fk_assignment_case FOREIGN KEY (case_id) REFERENCES accident_case (case_id) ON DELETE CASCADE
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4;

CREATE TABLE investigation_log (
    log_id      INT AUTO_INCREMENT PRIMARY KEY,
    findings    TEXT     NOT NULL,
    log_date    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    case_id     INT      NOT NULL,
    officer_id  INT      NOT NULL,   -- [cross-DB] users.user_id (User DB)
    CONSTRAINT fk_log_case FOREIGN KEY (case_id) REFERENCES accident_case (case_id) ON DELETE CASCADE
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4;

-- Evidence for a case. Photos sent with a public report are stored here too,
-- with report_id set, evidence_stage = 'Report', and case_id filled once the report becomes a case.
CREATE TABLE case_evidence (
    evidence_id       INT AUTO_INCREMENT PRIMARY KEY,
    file_path         VARCHAR(255) NOT NULL,
    description       VARCHAR(255) NULL,
    upload_date       DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    evidence_stage    VARCHAR(20)  NOT NULL,
    report_id         INT          NULL,   -- [cross-DB] accident_report.report_id (Report DB, SQL Server)
    case_id           INT          NULL,
    officer_id        INT          NULL,   -- [cross-DB] users.user_id (User DB); NULL when the public uploaded it
    evidence_type_id  INT          NOT NULL,
    CONSTRAINT chk_evidence_stage CHECK (evidence_stage IN ('Report', 'Investigation', 'Closure')),
    CONSTRAINT fk_evidence_case FOREIGN KEY (case_id) REFERENCES accident_case (case_id) ON DELETE CASCADE,
    CONSTRAINT fk_evidence_type FOREIGN KEY (evidence_type_id) REFERENCES case_evidence_type_lookup (evidence_type_id)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4;

-- ERD keeps the plate number as the key, so one plate can only be stored once.
CREATE TABLE involved_vehicle (
    vehicle_plate_number_id  VARCHAR(15)  PRIMARY KEY,
    vehicle_model            VARCHAR(100) NOT NULL,
    damage_status            VARCHAR(30)  NOT NULL,
    vehicle_type_id          INT          NOT NULL,
    case_id                  INT          NOT NULL,
    CONSTRAINT chk_damage_status CHECK (damage_status IN ('None', 'Minor', 'Moderate', 'Severe', 'Written off')),
    CONSTRAINT fk_vehicle_type FOREIGN KEY (vehicle_type_id) REFERENCES vehicle_type_lookup (vehicle_type_id),
    CONSTRAINT fk_vehicle_case FOREIGN KEY (case_id) REFERENCES accident_case (case_id) ON DELETE CASCADE
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4;

CREATE TABLE involved_person (
    identity_id              INT AUTO_INCREMENT PRIMARY KEY,
    full_name                VARCHAR(150) NOT NULL,
    contact_info             VARCHAR(50)  NULL,
    description              VARCHAR(255) NULL,
    vehicle_plate_number_id  VARCHAR(15)  NULL,   -- NULL for pedestrians and witnesses
    legal_status_id          INT          NOT NULL,
    injury_status_id         INT          NOT NULL,
    person_role_id           INT          NOT NULL,
    case_id                  INT          NOT NULL,
    CONSTRAINT fk_person_vehicle FOREIGN KEY (vehicle_plate_number_id) REFERENCES involved_vehicle (vehicle_plate_number_id),
    CONSTRAINT fk_person_legal   FOREIGN KEY (legal_status_id)  REFERENCES legal_status_lookup (legal_status_id),
    CONSTRAINT fk_person_injury  FOREIGN KEY (injury_status_id) REFERENCES injury_status_lookup (injury_status_id),
    CONSTRAINT fk_person_role    FOREIGN KEY (person_role_id)   REFERENCES person_role_lookup (person_role_id),
    CONSTRAINT fk_person_case    FOREIGN KEY (case_id)          REFERENCES accident_case (case_id) ON DELETE CASCADE
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4;

CREATE TABLE case_statement (
    case_statement_id  INT AUTO_INCREMENT PRIMARY KEY,
    file_path          VARCHAR(255) NOT NULL,
    recorded_date      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    statement_type     VARCHAR(30)  NOT NULL,
    identity_id        INT          NOT NULL,
    officer_id         INT          NOT NULL,   -- [cross-DB] users.user_id (User DB)
    CONSTRAINT fk_statement_person FOREIGN KEY (identity_id) REFERENCES involved_person (identity_id) ON DELETE CASCADE
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4;

-- Not in the original ERD. Written by the Python model (ai/), read by the hotspot map and dashboards.
CREATE TABLE hotspot_prediction (
    prediction_id       INT AUTO_INCREMENT PRIMARY KEY,
    zone_label          VARCHAR(150)  NOT NULL,
    district            VARCHAR(50)   NOT NULL,
    centre_latitude     DECIMAL(9, 6) NOT NULL,
    centre_longitude    DECIMAL(9, 6) NOT NULL,
    radius_m            INT           NOT NULL,
    accident_count      INT           NOT NULL,
    last_accident_date  DATETIME      NOT NULL,
    risk_score          DECIMAL(5, 4) NOT NULL,   -- probability of another accident within window_days, 0 to 1
    risk_level          VARCHAR(10)   NOT NULL,
    window_days         INT           NOT NULL,
    model_version       VARCHAR(30)   NOT NULL,
    generated_at        DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT chk_risk_score CHECK (risk_score BETWEEN 0 AND 1),
    CONSTRAINT chk_risk_level CHECK (risk_level IN ('Low', 'Medium', 'High', 'Critical'))
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4;

CREATE INDEX idx_case_status      ON accident_case (case_status_id);
CREATE INDEX idx_case_location    ON accident_case (location_id);
CREATE INDEX idx_assignment_case  ON case_assignment (case_id);
CREATE INDEX idx_assignment_officer ON case_assignment (officer_id);
CREATE INDEX idx_log_case         ON investigation_log (case_id);
CREATE INDEX idx_evidence_case    ON case_evidence (case_id);
CREATE INDEX idx_evidence_report  ON case_evidence (report_id);
CREATE INDEX idx_person_case      ON involved_person (case_id);
CREATE INDEX idx_vehicle_case     ON involved_vehicle (case_id);
CREATE INDEX idx_prediction_generated ON hotspot_prediction (generated_at);
