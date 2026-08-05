-- Migration 003 — réinitialisation de mot de passe consultant par code e-mail.
--
-- Corrige la prise de contrôle de compte : jusqu'ici POST /reset-password
-- changeait le mot de passe de n'importe quel consultant sans autre preuve que
-- la connaissance de son adresse e-mail. La route est supprimée et remplacée
-- par un code à usage unique envoyé sur la boîte du consultant lui-même
-- (POST /password/forgot puis POST /password/reset).
--
-- L'application crée et met à jour ces objets toute seule au premier appel des
-- nouvelles routes (ensure_password_reset_schema). Ce fichier sert à passer la
-- migration à la main et à garder une trace du schéma.
--
-- Lancer :  mysql -u <user> -p atelierby_db < app/crm/db/migrations/003_password_resets.sql

USE atelierby_db;

-- Codes de réinitialisation. Seul le SHA-256 du code est stocké : une fuite de
-- la table ne permet pas de rejouer un code.
CREATE TABLE IF NOT EXISTS crm_password_resets (
  id         INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  user_id    INT UNSIGNED NOT NULL,
  code_hash  CHAR(64)     NOT NULL,           -- sha256(code en majuscules)
  expires_at DATETIME     NOT NULL,           -- +30 minutes à la demande
  used_at    DATETIME     NULL,               -- non NULL = code consommé ou annulé
  attempts   TINYINT UNSIGNED NOT NULL DEFAULT 0,  -- 5 essais puis le code est brûlé
  request_ip VARCHAR(45)  NULL,
  created_at DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_user (user_id),
  KEY idx_code (code_hash)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Le journal d'accès doit pouvoir noter la demande de code et l'échec de saisie.
ALTER TABLE crm_login_log
  MODIFY COLUMN event ENUM('success','failure','logout','reset','reset_requested','reset_failure') NOT NULL;

-- ---------------------------------------------------------------------------
-- IMPORTANT — avant de passer en production
--
-- 1. Les deux comptes créés par 001_crm_users.sql ont un mot de passe publié
--    dans le dépôt ('atelier-crm'). Changez-les depuis Paramètres →
--    Consultants, ou ici :
--      UPDATE crm_users SET password_hash = '<hash bcrypt>' WHERE email = '...';
--
-- 2. La réinitialisation passe par l'envoi d'un e-mail : le SMTP doit être
--    configuré (CRM → Paramètres → E-mail). Sans SMTP, aucun code ne part et
--    seul un administrateur peut redonner un mot de passe (Paramètres →
--    Consultants). Si plus aucun administrateur n'a accès, la seule issue est
--    un UPDATE SQL comme ci-dessus.
-- ---------------------------------------------------------------------------
