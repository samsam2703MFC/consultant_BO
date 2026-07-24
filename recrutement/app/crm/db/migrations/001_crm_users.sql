-- Migration 001 — CRM consultant accounts + access journal.
--
-- Adds the two authentication tables to an existing atelierby_db WITHOUT
-- touching the CRM business data (crm_stages, crm_candidates, crm_notes, …).
--
-- The two auth tables are dropped first so the migration is safe to re-run and
-- so it repairs a partially-created `crm_users` (e.g. one missing the `role`
-- column, which raises "#1054 Unknown column 'role'"). These tables hold only
-- accounts + logs, so recreating them loses no candidate data.
--
-- Run:  mysql -u <user> -p atelierby_db < app/crm/db/migrations/001_crm_users.sql
--   or paste into phpMyAdmin (atelierby_db → SQL).

USE atelierby_db;

SET FOREIGN_KEY_CHECKS = 0;
DROP TABLE IF EXISTS crm_login_log;
DROP TABLE IF EXISTS crm_users;
SET FOREIGN_KEY_CHECKS = 1;

-- Consultant accounts — who may sign in to the CRM back-office.
CREATE TABLE crm_users (
  id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  email         VARCHAR(190) NOT NULL,
  password_hash VARCHAR(255) NOT NULL,          -- bcrypt (PHP password_hash)
  name          VARCHAR(160) NOT NULL,
  role          ENUM('admin','consultant') NOT NULL DEFAULT 'consultant',
  active        TINYINT(1) NOT NULL DEFAULT 1,  -- 0 = access revoked, keeps the row
  created_at    TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  last_login_at TIMESTAMP NULL DEFAULT NULL,
  UNIQUE KEY uq_crm_users_email (email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Access journal — one row per login attempt / logout, referencing crm_users.
CREATE TABLE crm_login_log (
  id         BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id    INT UNSIGNED NULL,                 -- NULL when the e-mail matched no account
  email      VARCHAR(190) NOT NULL,             -- the e-mail that was submitted
  event      ENUM('success','failure','logout','reset') NOT NULL,
  ip         VARCHAR(45) NULL,
  user_agent VARCHAR(255) NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_crm_login_log_user (user_id),
  INDEX idx_crm_login_log_created (created_at),
  FOREIGN KEY (user_id) REFERENCES crm_users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Seed consultants. Both passwords are 'atelier-crm' (bcrypt) — CHANGE THEM in
-- production (UPDATE crm_users SET password_hash = ... , or create real accounts).
INSERT INTO crm_users (email, password_hash, name, role) VALUES
 ('admin@latelierby.be',          '$2y$12$gUWkNDHO9OUaYNAGZ80s9eP0n7Pe7IcCZ1Sp/UZPBhzGOtWRhOvoy', 'Administrateur', 'admin'),
 ('pierre.boseret@latelierby.be', '$2y$12$5JI8gCkg9zOja4IDBGIb2OYNB29A/2lWFZUm3PUCMyAoI8nJPkLNO', 'Pierre Boseret', 'consultant');
