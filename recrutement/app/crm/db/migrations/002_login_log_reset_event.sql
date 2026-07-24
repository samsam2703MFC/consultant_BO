-- Migration 002 — record password resets in the access journal.
--
-- Adds the 'reset' value to crm_login_log.event so POST /reset-password can be
-- logged. Safe to run on an existing database; touches only the column type.
--
-- Run:  mysql -u <user> -p atelierby_db < app/crm/db/migrations/002_login_log_reset_event.sql

USE atelierby_db;

ALTER TABLE crm_login_log
  MODIFY COLUMN event ENUM('success','failure','logout','reset') NOT NULL;
