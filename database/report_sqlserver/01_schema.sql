-- RoadSafe Melaka: Road Accident Reporting database
-- DBMS: Microsoft SQL Server 2019+ (Windows)
-- Create the database once first:  CREATE DATABASE roadsafe_report;
-- Then run this file while connected to roadsafe_report (SSMS or DBeaver).
-- Re-running this file drops and recreates every table in this module.
--
-- Columns marked [cross-DB] hold an ID from another member's database.
-- They cannot be real foreign keys across servers, so the Laravel app checks them.

IF OBJECT_ID('dbo.accident_location', 'U') IS NOT NULL DROP TABLE dbo.accident_location;
IF OBJECT_ID('dbo.accident_report', 'U')   IS NOT NULL DROP TABLE dbo.accident_report;
IF OBJECT_ID('dbo.accident_verify', 'U')   IS NOT NULL DROP TABLE dbo.accident_verify;
GO

-- A traffic police decision on one report. A verified report gets a case in the Case database.
CREATE TABLE dbo.accident_verify (
    verify_id            INT IDENTITY(1, 1) PRIMARY KEY,
    verification_status  NVARCHAR(20) NOT NULL,
    verification_date    DATETIME2(0) NOT NULL DEFAULT SYSDATETIME(),
    case_id              INT NULL,           -- [cross-DB] accident_case.case_id (Case DB, MySQL); NULL when rejected
    CONSTRAINT chk_verify_status CHECK (verification_status IN (N'Verified', N'Rejected'))
);
GO

CREATE TABLE dbo.accident_report (
    report_id         INT IDENTITY(1, 1) PRIMARY KEY,
    reporter_name     NVARCHAR(150) NOT NULL,
    report_type       NVARCHAR(50)  NOT NULL,
    date_submitted    DATETIME2(0)  NOT NULL DEFAULT SYSDATETIME(),
    reporter_contact  NVARCHAR(50)  NOT NULL,
    statement         NVARCHAR(MAX) NOT NULL,
    status            NVARCHAR(20)  NOT NULL DEFAULT N'Pending',
    latitude          DECIMAL(9, 6) NOT NULL,
    longitude         DECIMAL(9, 6) NOT NULL,
    -- Photos sent with a report are stored in case_evidence (Case DB) with this report_id and evidence_stage 'Report'.
    user_id          INT NOT NULL,          -- [cross-DB] users.user_id (User DB, MySQL)
    verify_id         INT NULL,              -- NULL until traffic police verify or reject
    CONSTRAINT chk_report_status CHECK (status IN (N'Pending', N'Verified', N'Rejected')),
    CONSTRAINT chk_report_lat CHECK (latitude BETWEEN -90 AND 90),
    CONSTRAINT chk_report_lng CHECK (longitude BETWEEN -180 AND 180),
    CONSTRAINT fk_report_verify FOREIGN KEY (verify_id) REFERENCES dbo.accident_verify (verify_id)
);
GO

CREATE TABLE dbo.accident_location (
    location_id           INT IDENTITY(1, 1) PRIMARY KEY,
    location_description  NVARCHAR(255) NOT NULL,
    location_verified     BIT NOT NULL DEFAULT 0,
    report_id             INT NOT NULL,
    CONSTRAINT fk_location_report FOREIGN KEY (report_id) REFERENCES dbo.accident_report (report_id) ON DELETE CASCADE
);
GO

CREATE INDEX idx_report_status ON dbo.accident_report (status, date_submitted);
CREATE INDEX idx_report_user   ON dbo.accident_report (user_id);
CREATE INDEX idx_location_report ON dbo.accident_location (report_id);
GO
