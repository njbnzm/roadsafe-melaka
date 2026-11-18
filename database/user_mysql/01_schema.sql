-- RoadSafe Melaka: User Management database
-- DBMS: MySQL 8 / MariaDB 10.4+ (Exabytes hosting)
-- Run inside the database you created in cPanel (phpMyAdmin > SQL tab, or DBeaver).
-- Re-running this file drops and recreates every table in this module.
-- Table names are in capitals. MySQL on Linux hosting is case-sensitive, so queries must use USERS, not users.

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;
DROP TABLE IF EXISTS STAFF;
DROP TABLE IF EXISTS USERS;
DROP TABLE IF EXISTS ORGANIZATION;
DROP TABLE IF EXISTS ROLE;
SET FOREIGN_KEY_CHECKS = 1;

CREATE TABLE ROLE (
    role_id VARCHAR(20) PRIMARY KEY,
    role_name VARCHAR(50) NOT NULL UNIQUE,
    description VARCHAR(500)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4;

CREATE TABLE ORGANIZATION (
    organization_id VARCHAR(20) PRIMARY KEY,
    organization_name VARCHAR(150) NOT NULL,
    organization_type VARCHAR(80) NOT NULL
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4;

-- ERD entity USER. Named USERS because USER is a reserved word in SQL Server and PostgreSQL.
CREATE TABLE USERS (
    user_id VARCHAR(20) PRIMARY KEY,
    full_name VARCHAR(150) NOT NULL,
    email VARCHAR(150) NOT NULL UNIQUE,
    password VARCHAR(255) NOT NULL,          -- bcrypt hash, never plain text
    phone_number VARCHAR(20),
    account_status VARCHAR(40) NOT NULL,
    created_at DATETIME NOT NULL,
    role_id VARCHAR(20) NOT NULL,
    remember_token VARCHAR(100),             -- used by Laravel's "remember me"

    CONSTRAINT chk_users_status
        CHECK (account_status IN ('Active', 'Pending', 'Suspended')),

    CONSTRAINT fk_users_role
        FOREIGN KEY (role_id)
        REFERENCES ROLE(role_id)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4;

-- Officers and inspectors who belong to an agency. Public users have no STAFF row.
CREATE TABLE STAFF (
    user_id VARCHAR(20) PRIMARY KEY,
    job_title VARCHAR(100) NOT NULL,
    organization_id VARCHAR(20) NOT NULL,
    employment_status VARCHAR(40) NOT NULL,

    CONSTRAINT chk_staff_status
        CHECK (employment_status IN ('Active', 'On Leave', 'Inactive')),

    CONSTRAINT fk_staff_user
        FOREIGN KEY (user_id)
        REFERENCES USERS(user_id),

    CONSTRAINT fk_staff_organization
        FOREIGN KEY (organization_id)
        REFERENCES ORGANIZATION(organization_id)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4;

CREATE INDEX idx_users_role ON USERS (role_id);
CREATE INDEX idx_staff_organization ON STAFF (organization_id);
