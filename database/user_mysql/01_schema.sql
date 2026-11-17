-- RoadSafe Melaka: User Management database
-- DBMS: MySQL 8 / MariaDB 10.4+ (Exabytes hosting), Windows client
-- Run inside the database you created in cPanel (e.g. phpMyAdmin > SQL tab, or DBeaver).
-- Re-running this file drops and recreates every table in this module.

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;
DROP TABLE IF EXISTS staff;
DROP TABLE IF EXISTS users;
DROP TABLE IF EXISTS organization;
DROP TABLE IF EXISTS role;
SET FOREIGN_KEY_CHECKS = 1;

CREATE TABLE role (
    role_id      INT AUTO_INCREMENT PRIMARY KEY,
    role_name    VARCHAR(50)  NOT NULL UNIQUE,
    description  VARCHAR(255) NULL
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4;

CREATE TABLE organization (
    organization_id    INT AUTO_INCREMENT PRIMARY KEY,
    organization_name  VARCHAR(150) NOT NULL,
    organization_type  VARCHAR(50)  NOT NULL
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4;

-- ERD entity USER. Named "users" because USER is a reserved word in SQL Server and PostgreSQL,
-- and the same name is used in queries from every module.
CREATE TABLE users (
    user_id         INT AUTO_INCREMENT PRIMARY KEY,
    full_name       VARCHAR(150) NOT NULL,
    email           VARCHAR(150) NOT NULL UNIQUE,
    password        VARCHAR(255) NOT NULL,          -- bcrypt hash, never plain text
    phone_number    VARCHAR(20)  NULL,
    account_status  VARCHAR(20)  NOT NULL DEFAULT 'Active',
    created_at      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    role_id         INT          NOT NULL,
    remember_token  VARCHAR(100) NULL,              -- used by Laravel's "remember me"
    CONSTRAINT chk_users_status CHECK (account_status IN ('Active', 'Pending', 'Suspended')),
    CONSTRAINT fk_users_role FOREIGN KEY (role_id) REFERENCES role (role_id)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4;

-- Officers and inspectors who belong to an agency. Public users have no staff row.
CREATE TABLE staff (
    user_id            INT          PRIMARY KEY,
    job_title          VARCHAR(100) NOT NULL,
    organization_id    INT          NOT NULL,
    employment_status  VARCHAR(20)  NOT NULL DEFAULT 'Active',
    CONSTRAINT chk_staff_status CHECK (employment_status IN ('Active', 'On Leave', 'Inactive')),
    CONSTRAINT fk_staff_user FOREIGN KEY (user_id) REFERENCES users (user_id) ON DELETE CASCADE,
    CONSTRAINT fk_staff_org  FOREIGN KEY (organization_id) REFERENCES organization (organization_id)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4;

CREATE INDEX idx_users_role ON users (role_id);
CREATE INDEX idx_staff_org  ON staff (organization_id);
