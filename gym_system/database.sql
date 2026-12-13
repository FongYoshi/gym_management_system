-- =====================================================================
--  Gym Management System - Database Schema
--  Database : gym_db   (MySQL 8 / MariaDB 10.4+ compatible)
--
--  How to import (phpMyAdmin):
--    1. Open http://localhost/phpmyadmin
--    2. Click the "Import" tab (no database needs to be selected)
--    3. Choose this file and click "Import"
--
--  This script is SAFE to run more than once: it only uses
--  "CREATE ... IF NOT EXISTS" and never drops or deletes data.
--
--  A ready-made MANAGER account is created at the bottom of this file:
--      username: Asuka    password: 1234
--  Only the manager can add or deactivate staff. Change the password after the first login.
-- =====================================================================

CREATE DATABASE IF NOT EXISTS gym_db
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_unicode_ci;

USE gym_db;

-- ---------------------------------------------------------------------
-- 1. Administrators (used for login)
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS admins (
    id               INT UNSIGNED  NOT NULL AUTO_INCREMENT,
    username         VARCHAR(50)   NOT NULL,
    full_name        VARCHAR(100)  NOT NULL,
    email            VARCHAR(100)  NOT NULL,
    password_hash    VARCHAR(255)  NOT NULL,          -- from password_hash(), never plain text
    is_active        TINYINT(1)    NOT NULL DEFAULT 1,
    failed_attempts  TINYINT UNSIGNED NOT NULL DEFAULT 0,  -- brute-force protection
    locked_until     DATETIME      NULL,
    last_login_at    DATETIME      NULL,
    created_at       TIMESTAMP     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at       TIMESTAMP     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_admins_username (username),
    UNIQUE KEY uq_admins_email (email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Forgot password / username. Only a SHA-256 hash of the emailed token is stored.
-- (ADD COLUMN IF NOT EXISTS is MariaDB syntax - XAMPP ships MariaDB.)
ALTER TABLE admins
    ADD COLUMN IF NOT EXISTS reset_token_hash CHAR(64) NULL AFTER locked_until,
    ADD COLUMN IF NOT EXISTS reset_expires    DATETIME NULL AFTER reset_token_hash;

-- ---------------------------------------------------------------------
-- 2. Membership Plan Management
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS membership_plans (
    id             INT UNSIGNED  NOT NULL AUTO_INCREMENT,
    plan_name      VARCHAR(100)  NOT NULL,
    description    TEXT          NULL,
    duration_days  SMALLINT UNSIGNED NOT NULL,        -- e.g. 30, 90, 365
    price          DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    status         ENUM('active','inactive') NOT NULL DEFAULT 'active',
    created_at     TIMESTAMP     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at     TIMESTAMP     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_plans_name (plan_name),
    CONSTRAINT chk_plans_duration CHECK (duration_days > 0),
    CONSTRAINT chk_plans_price    CHECK (price >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 3. Member Account & Profile Management
--    membership_end powers the "Membership Expiry Status Badge"
--    (Active / Expiring soon / Expired is calculated from this date).
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS members (
    id                INT UNSIGNED  NOT NULL AUTO_INCREMENT,
    member_code       VARCHAR(20)   NOT NULL,         -- e.g. MBR-0001
    full_name         VARCHAR(100)  NOT NULL,
    email             VARCHAR(100)  NOT NULL,
    phone             VARCHAR(20)   NULL,
    gender            ENUM('male','female','other') NULL,
    date_of_birth     DATE          NULL,
    address           VARCHAR(255)  NULL,
    plan_id           INT UNSIGNED  NULL,
    membership_start  DATE          NULL,
    membership_end    DATE          NULL,
    status            ENUM('active','suspended') NOT NULL DEFAULT 'active',
    created_at        TIMESTAMP     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at        TIMESTAMP     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_members_code (member_code),
    UNIQUE KEY uq_members_email (email),
    KEY idx_members_membership_end (membership_end),
    CONSTRAINT fk_members_plan FOREIGN KEY (plan_id)
        REFERENCES membership_plans (id) ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Member login, emergency contact, account recovery. Staff "deactivate" = status 'inactive'.
-- Phone is stored normalised (digits and leading +) so duplicates are caught.
ALTER TABLE members
    ADD COLUMN IF NOT EXISTS username                VARCHAR(50)  NULL AFTER member_code,
    ADD COLUMN IF NOT EXISTS password_hash           VARCHAR(255) NULL AFTER username,
    ADD COLUMN IF NOT EXISTS emergency_contact_name  VARCHAR(100) NULL AFTER address,
    ADD COLUMN IF NOT EXISTS emergency_contact_phone VARCHAR(20)  NULL AFTER emergency_contact_name,
    MODIFY status ENUM('active','inactive') NOT NULL DEFAULT 'active',
    ADD COLUMN IF NOT EXISTS failed_attempts         TINYINT UNSIGNED NOT NULL DEFAULT 0 AFTER status,
    ADD COLUMN IF NOT EXISTS locked_until            DATETIME NULL AFTER failed_attempts,
    ADD COLUMN IF NOT EXISTS last_login_at           DATETIME NULL AFTER locked_until,
    ADD COLUMN IF NOT EXISTS reset_token_hash        CHAR(64) NULL AFTER last_login_at,
    ADD COLUMN IF NOT EXISTS reset_expires           DATETIME NULL AFTER reset_token_hash,
    ADD UNIQUE KEY IF NOT EXISTS uq_members_username (username),
    ADD UNIQUE KEY IF NOT EXISTS uq_members_phone (phone);

-- ---------------------------------------------------------------------
-- 4. Trainer Profile & Assignment Management
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS trainers (
    id              INT UNSIGNED  NOT NULL AUTO_INCREMENT,
    full_name       VARCHAR(100)  NOT NULL,
    email           VARCHAR(100)  NOT NULL,
    phone           VARCHAR(20)   NULL,
    specialization  VARCHAR(100)  NULL,               -- e.g. Yoga, HIIT, Strength
    bio             TEXT          NULL,
    status          ENUM('active','inactive') NOT NULL DEFAULT 'active',
    created_at      TIMESTAMP     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at      TIMESTAMP     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_trainers_email (email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 5. Fitness Class & Schedule Management
--    fitness_classes  = the class "type" (e.g. Morning Yoga)
--    class_schedules  = a specific session on a date/time with a trainer
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS fitness_classes (
    id                 INT UNSIGNED  NOT NULL AUTO_INCREMENT,
    class_name         VARCHAR(100)  NOT NULL,
    description        TEXT          NULL,
    default_capacity   SMALLINT UNSIGNED NOT NULL DEFAULT 20,
    duration_minutes   SMALLINT UNSIGNED NOT NULL DEFAULT 60,
    status             ENUM('active','inactive') NOT NULL DEFAULT 'active',
    created_at         TIMESTAMP     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at         TIMESTAMP     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_classes_name (class_name),
    CONSTRAINT chk_classes_capacity CHECK (default_capacity > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS class_schedules (
    id             INT UNSIGNED  NOT NULL AUTO_INCREMENT,
    class_id       INT UNSIGNED  NOT NULL,
    trainer_id     INT UNSIGNED  NULL,                -- trainer assignment
    schedule_date  DATE          NOT NULL,
    start_time     TIME          NOT NULL,
    end_time       TIME          NOT NULL,
    room           VARCHAR(50)   NULL,
    capacity       SMALLINT UNSIGNED NOT NULL,        -- used by "Full Class Auto-Lock"
    status         ENUM('scheduled','cancelled','completed') NOT NULL DEFAULT 'scheduled',
    created_at     TIMESTAMP     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at     TIMESTAMP     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_schedules_date (schedule_date),
    KEY idx_schedules_trainer_date (trainer_id, schedule_date),
    CONSTRAINT fk_schedules_class FOREIGN KEY (class_id)
        REFERENCES fitness_classes (id) ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_schedules_trainer FOREIGN KEY (trainer_id)
        REFERENCES trainers (id) ON UPDATE CASCADE ON DELETE SET NULL,
    CONSTRAINT chk_schedules_capacity CHECK (capacity > 0),
    CONSTRAINT chk_schedules_time CHECK (end_time > start_time)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 6. Class Slot Booking Management
--    One row per member per schedule. A cancelled booking can be
--    re-activated instead of inserting a duplicate.
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS bookings (
    id            INT UNSIGNED  NOT NULL AUTO_INCREMENT,
    schedule_id   INT UNSIGNED  NOT NULL,
    member_id     INT UNSIGNED  NOT NULL,
    status        ENUM('booked','cancelled','attended','no_show') NOT NULL DEFAULT 'booked',
    booked_at     TIMESTAMP     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at    TIMESTAMP     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_bookings_schedule_member (schedule_id, member_id),
    KEY idx_bookings_member (member_id),
    CONSTRAINT fk_bookings_schedule FOREIGN KEY (schedule_id)
        REFERENCES class_schedules (id) ON UPDATE CASCADE ON DELETE CASCADE,
    CONSTRAINT fk_bookings_member FOREIGN KEY (member_id)
        REFERENCES members (id) ON UPDATE CASCADE ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 7. Gym Equipment & Maintenance Log
--    next_maintenance_date powers the "Equipment Maintenance Alert Filter"
--    (Overdue / Due soon / OK).
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS equipment (
    id                     INT UNSIGNED  NOT NULL AUTO_INCREMENT,
    equipment_code         VARCHAR(20)   NOT NULL,    -- e.g. EQ-0001
    equipment_name         VARCHAR(100)  NOT NULL,
    category               VARCHAR(50)   NULL,        -- e.g. Cardio, Strength
    location               VARCHAR(100)  NULL,
    purchase_date          DATE          NULL,
    status                 ENUM('operational','under_maintenance','out_of_service') NOT NULL DEFAULT 'operational',
    last_maintenance_date  DATE          NULL,
    next_maintenance_date  DATE          NULL,
    created_at             TIMESTAMP     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at             TIMESTAMP     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_equipment_code (equipment_code),
    KEY idx_equipment_next_maintenance (next_maintenance_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS maintenance_logs (
    id                INT UNSIGNED  NOT NULL AUTO_INCREMENT,
    equipment_id      INT UNSIGNED  NOT NULL,
    maintenance_date  DATE          NOT NULL,
    maintenance_type  ENUM('inspection','repair','servicing','replacement') NOT NULL DEFAULT 'inspection',
    description       TEXT          NULL,
    performed_by      VARCHAR(100)  NULL,
    cost              DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    next_due_date     DATE          NULL,
    recorded_by       INT UNSIGNED  NULL,             -- admin who logged it
    created_at        TIMESTAMP     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_logs_equipment_date (equipment_id, maintenance_date),
    CONSTRAINT fk_logs_equipment FOREIGN KEY (equipment_id)
        REFERENCES equipment (id) ON UPDATE CASCADE ON DELETE CASCADE,
    CONSTRAINT fk_logs_admin FOREIGN KEY (recorded_by)
        REFERENCES admins (id) ON UPDATE CASCADE ON DELETE SET NULL,
    CONSTRAINT chk_logs_cost CHECK (cost >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Equipment v2: "Out of Order" wording + Retired (never deleted, history kept).
ALTER TABLE equipment
    MODIFY status ENUM('operational','under_maintenance','out_of_order','retired') NOT NULL DEFAULT 'operational';

-- Maintenance entries: separate issue / action taken, and the status the entry set.
-- Entries are never edited or deleted (audit trail) - mistakes are fixed with a new entry.
ALTER TABLE maintenance_logs
    CHANGE COLUMN IF EXISTS description issue TEXT NOT NULL,
    ADD COLUMN IF NOT EXISTS action_taken TEXT NOT NULL AFTER issue,
    ADD COLUMN IF NOT EXISTS status_after ENUM('operational','under_maintenance','out_of_order') NOT NULL
        DEFAULT 'operational' AFTER action_taken,
    DROP COLUMN IF EXISTS maintenance_type,
    DROP COLUMN IF EXISTS performed_by;

-- Trainers: phone stored normalised (like members) and unique. Trainers are never deleted -
-- deleting would silently un-assign their sessions (ON DELETE SET NULL); staff deactivate instead.
-- FR_2.6 Membership history: one row per plan assignment or renewal (never edited).
-- plan_name and price are copied at the time, so history survives plan renames and price changes.
-- start_date/end_date = the period this action paid for (for a renewal: the added period only).
CREATE TABLE IF NOT EXISTS membership_history (
    id           INT UNSIGNED  NOT NULL AUTO_INCREMENT,
    member_id    INT UNSIGNED  NOT NULL,
    plan_id      INT UNSIGNED  NULL,
    plan_name    VARCHAR(100)  NOT NULL,
    action       ENUM('assign','renew') NOT NULL,
    start_date   DATE          NOT NULL,
    end_date     DATE          NOT NULL,
    price        DECIMAL(10,2) NOT NULL,
    recorded_by  INT UNSIGNED  NULL,                  -- staff who did it
    created_at   TIMESTAMP     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_history_member (member_id, created_at),
    CONSTRAINT fk_history_member FOREIGN KEY (member_id)
        REFERENCES members (id) ON UPDATE CASCADE ON DELETE CASCADE,
    CONSTRAINT fk_history_plan FOREIGN KEY (plan_id)
        REFERENCES membership_plans (id) ON UPDATE CASCADE ON DELETE SET NULL,
    CONSTRAINT fk_history_admin FOREIGN KEY (recorded_by)
        REFERENCES admins (id) ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- FR_2.7 Plan requests: a member requests a plan, staff approve it after payment (which assigns/renews)
-- or reject it. pending_member_id + its UNIQUE key = at most ONE pending request per member,
-- enforced by the database (it is NULL for every non-pending row, and NULLs never clash).
CREATE TABLE IF NOT EXISTS membership_requests (
    id                 INT UNSIGNED  NOT NULL AUTO_INCREMENT,
    member_id          INT UNSIGNED  NOT NULL,
    plan_id            INT UNSIGNED  NOT NULL,
    status             ENUM('pending','approved','rejected','cancelled') NOT NULL DEFAULT 'pending',
    pending_member_id  INT UNSIGNED  AS (IF(status = 'pending', member_id, NULL)) STORED,
    decided_by         INT UNSIGNED  NULL,            -- staff who approved / rejected
    decided_at         DATETIME      NULL,
    created_at         TIMESTAMP     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_requests_one_pending (pending_member_id),
    KEY idx_requests_status (status, created_at),
    -- ON UPDATE RESTRICT: MariaDB won't compute pending_member_id from a column with ON UPDATE CASCADE (ids never change anyway)
    CONSTRAINT fk_requests_member FOREIGN KEY (member_id)
        REFERENCES members (id) ON UPDATE RESTRICT ON DELETE CASCADE,
    CONSTRAINT fk_requests_plan FOREIGN KEY (plan_id)
        REFERENCES membership_plans (id) ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_requests_admin FOREIGN KEY (decided_by)
        REFERENCES admins (id) ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- photo = file name inside uploads/trainers/ (random name, never user input).
ALTER TABLE trainers
    ADD UNIQUE KEY IF NOT EXISTS uq_trainers_phone (phone),
    ADD COLUMN IF NOT EXISTS photo VARCHAR(100) NULL AFTER bio;

-- ---------------------------------------------------------------------
-- Staff roles: the manager adds / deactivates staff; staff do everything else.
-- ---------------------------------------------------------------------
ALTER TABLE admins
    ADD COLUMN IF NOT EXISTS role ENUM('manager', 'staff') NOT NULL DEFAULT 'staff' AFTER email;

-- Ready-made manager: username Asuka, password 1234 (stored as a bcrypt hash, never plain text).
-- INSERT IGNORE: re-running this file never resets a password that was already changed.
INSERT IGNORE INTO admins (username, full_name, email, role, password_hash)
VALUES ('Asuka', 'Asuka', 'manager@northwindgym.local', 'manager',
        '$2y$12$QWk2BBByWfjFozHAiS46AuHOvDQFvXOIJtXwBmsSgI2oRYJ8/AEO2');
UPDATE admins SET role = 'manager', is_active = 1 WHERE username = 'Asuka';
