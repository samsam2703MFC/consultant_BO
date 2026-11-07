-- Schéma de référence de la base du Recrutement (CRM, questionnaire public, page franchise, pwa_rec_own)
-- Relevé sur la production le 2026-11-07 (131 tables, 8.0.46-0ubuntu0.22.04.4, collation de la base utf8mb4_0900_ai_ci).
-- GÉNÉRÉ par tools/schema-reference.php (workflow « Schéma de référence ») : ne pas éditer à la main.
-- Structure seulement, aucune donnée. Aucun DROP : rejouer ce fichier ne crée que les tables absentes.
-- Le code reste maître du schéma (créations et reprises sous drapeau) : ce fichier dit ce qui existe.

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;   -- tables rangées par nom : une clé étrangère peut viser une table plus bas

CREATE TABLE IF NOT EXISTS `crm_agence_biens` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `agence_id` int unsigned NOT NULL,
  `contact_id` int unsigned DEFAULT NULL,
  `titre` varchar(190) NOT NULL DEFAULT '',
  `adresse` varchar(255) DEFAULT NULL,
  `cp` varchar(10) DEFAULT NULL,
  `ville` varchar(80) DEFAULT NULL,
  `surface` int unsigned DEFAULT NULL,
  `loyer` int unsigned DEFAULT NULL,
  `prix` int unsigned DEFAULT NULL,
  `lien` varchar(500) DEFAULT NULL,
  `statut` varchar(12) NOT NULL DEFAULT 'propose',
  `msg_id` int unsigned DEFAULT NULL,
  `opp_id` int unsigned DEFAULT NULL,
  `lat` decimal(9,6) DEFAULT NULL,
  `lng` decimal(9,6) DEFAULT NULL,
  `notes` text,
  `par` varchar(160) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `expansion_id` int unsigned DEFAULT NULL,
  `parking` varchar(60) DEFAULT NULL,
  `dispo` varchar(80) DEFAULT NULL,
  `motif` varchar(80) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `agence_id` (`agence_id`),
  KEY `statut` (`statut`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS `crm_agence_contacts` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `agence_id` int unsigned NOT NULL,
  `prenom` varchar(80) NOT NULL DEFAULT '',
  `nom` varchar(80) NOT NULL DEFAULT '',
  `fonction` varchar(120) DEFAULT NULL,
  `email` varchar(190) DEFAULT NULL,
  `telephone` varchar(40) DEFAULT NULL,
  `lang` char(2) NOT NULL DEFAULT 'fr',
  `nl_choix` varchar(8) DEFAULT NULL,
  `nl_stop` datetime DEFAULT NULL,
  `notes` text,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `prospecte_le` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `agence_id` (`agence_id`),
  KEY `email` (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS `crm_agence_pistes` (
  `place_id` varchar(190) NOT NULL,
  `nom` varchar(190) NOT NULL DEFAULT '',
  `adresse` varchar(255) DEFAULT NULL,
  `cp` varchar(10) DEFAULT NULL,
  `ville` varchar(80) DEFAULT NULL,
  `province` varchar(40) DEFAULT NULL,
  `lang` char(2) NOT NULL DEFAULT 'fr',
  `site` varchar(255) DEFAULT NULL,
  `domaine` varchar(120) DEFAULT NULL,
  `telephone` varchar(40) DEFAULT NULL,
  `note` decimal(2,1) DEFAULT NULL,
  `avis` int DEFAULT NULL,
  `lat` decimal(9,6) DEFAULT NULL,
  `lng` decimal(9,6) DEFAULT NULL,
  `email` varchar(190) DEFAULT NULL,
  `email_etat` varchar(10) NOT NULL DEFAULT '',
  `emails_autres` varchar(500) DEFAULT NULL,
  `requete` varchar(120) DEFAULT NULL,
  `agence_id` int unsigned DEFAULT NULL,
  `ecarte` tinyint(1) NOT NULL DEFAULT '0',
  `trouve_le` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `maj_le` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`place_id`),
  KEY `province` (`province`),
  KEY `domaine` (`domaine`),
  KEY `agence_id` (`agence_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS `crm_agence_recherches` (
  `cle` varchar(160) NOT NULL,
  `cp` varchar(10) DEFAULT NULL,
  `commune` varchar(120) NOT NULL DEFAULT '',
  `n` int NOT NULL DEFAULT '0',
  `erreur` varchar(255) DEFAULT NULL,
  `le` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`cle`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS `crm_agence_suivi` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `jeton` char(32) NOT NULL,
  `msg_id` int unsigned DEFAULT NULL,
  `contact_id` int unsigned NOT NULL,
  `agence_id` int unsigned NOT NULL,
  `expansion_id` int unsigned DEFAULT NULL,
  `email` varchar(190) NOT NULL DEFAULT '',
  `lang` char(2) NOT NULL DEFAULT 'fr',
  `objet` varchar(255) NOT NULL DEFAULT '',
  `lieu` varchar(120) NOT NULL DEFAULT '',
  `accuse` tinyint(1) NOT NULL DEFAULT '0',
  `lien` tinyint(1) NOT NULL DEFAULT '0',
  `envoye_le` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `lu_le` datetime DEFAULT NULL,
  `ouvertures` int NOT NULL DEFAULT '0',
  `telechargements` int NOT NULL DEFAULT '0',
  `premiere_ouv` datetime DEFAULT NULL,
  `derniere_ouv` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `u_jeton` (`jeton`),
  KEY `contact_id` (`contact_id`),
  KEY `agence_id` (`agence_id`),
  KEY `expansion_id` (`expansion_id`),
  KEY `email` (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS `crm_agence_suivi_evt` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `suivi_id` int unsigned NOT NULL,
  `sorte` varchar(12) NOT NULL,
  `le` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `suivi_id` (`suivi_id`,`le`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS `crm_agences` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `nom` varchar(160) NOT NULL,
  `type` varchar(16) NOT NULL DEFAULT 'agence',
  `site` varchar(255) DEFAULT NULL,
  `domaine` varchar(120) DEFAULT NULL,
  `email` varchar(190) DEFAULT NULL,
  `telephone` varchar(40) DEFAULT NULL,
  `adresse` varchar(255) DEFAULT NULL,
  `cp` varchar(10) DEFAULT NULL,
  `ville` varchar(80) DEFAULT NULL,
  `zone` varchar(255) DEFAULT NULL,
  `statut` varchar(16) NOT NULL DEFAULT 'actif',
  `notes` text,
  `par` varchar(160) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `place_id` varchar(190) DEFAULT NULL,
  `email_etat` varchar(10) NOT NULL DEFAULT '',
  `email_cherche_le` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `domaine` (`domaine`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS `crm_appointments` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `prospect` varchar(200) DEFAULT NULL,
  `title` varchar(200) NOT NULL,
  `starts_at` datetime NOT NULL,
  `ends_at` datetime DEFAULT NULL,
  `location` varchar(200) DEFAULT NULL,
  `notes` text,
  `status` enum('prevu','confirme','annule','termine') NOT NULL DEFAULT 'prevu',
  `gcal_event_id` varchar(255) DEFAULT NULL,
  `gcal_event_id_2` varchar(255) DEFAULT NULL,
  `gcal_link` varchar(500) DEFAULT NULL,
  `reminded_at` datetime DEFAULT NULL,
  `created_by` varchar(160) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `appt_type` varchar(20) NOT NULL DEFAULT 'physique',
  `meet_url` varchar(500) DEFAULT NULL,
  `host_name` varchar(160) DEFAULT NULL,
  `host_email` varchar(190) DEFAULT NULL,
  `host_phone` varchar(60) DEFAULT NULL,
  `host_notified_at` datetime DEFAULT NULL,
  `guests` text,
  PRIMARY KEY (`id`),
  KEY `idx_crm_appts_start` (`starts_at`),
  KEY `idx_crm_appts_prospect` (`prospect`),
  KEY `idx_appts_pros_debut` (`prospect`,`starts_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS `crm_audit_log` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `user_id` int unsigned DEFAULT NULL,
  `user_name` varchar(160) NOT NULL DEFAULT '',
  `user_email` varchar(190) NOT NULL DEFAULT '',
  `session_id` varchar(64) NOT NULL DEFAULT '',
  `action` varchar(64) NOT NULL,
  `entity_type` varchar(48) NOT NULL DEFAULT '',
  `entity_ref` varchar(190) NOT NULL DEFAULT '',
  `detail` text,
  `ip` varchar(45) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_audit_user` (`user_id`),
  KEY `idx_audit_created` (`created_at`),
  KEY `idx_audit_entity` (`entity_type`,`entity_ref`),
  KEY `idx_audit_action` (`action`),
  KEY `idx_audit_ref` (`entity_ref`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS `crm_campaign_emplacements` (
  `campaign_id` int unsigned NOT NULL,
  `emplacement_id` int unsigned NOT NULL,
  PRIMARY KEY (`campaign_id`,`emplacement_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS `crm_campaigns` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `position` int unsigned NOT NULL DEFAULT '0',
  `name` varchar(160) NOT NULL,
  `ctype` varchar(80) NOT NULL DEFAULT '',
  `platform` varchar(80) NOT NULL DEFAULT '',
  `start_date` date DEFAULT NULL,
  `end_date` date DEFAULT NULL,
  `spend` decimal(12,2) NOT NULL DEFAULT '0.00',
  `archived` tinyint(1) NOT NULL DEFAULT '0',
  `created_by` varchar(160) NOT NULL DEFAULT '',
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `emplacement_id` int unsigned DEFAULT NULL,
  `meta_campaign_id` varchar(40) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_crm_campaigns_pos` (`position`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS `crm_cand_photos` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `cand_id` int unsigned DEFAULT NULL,
  `email` varchar(190) DEFAULT NULL,
  `mime` varchar(40) NOT NULL,
  `data` mediumblob NOT NULL,
  `source` varchar(20) NOT NULL DEFAULT '',
  `par` varchar(160) NOT NULL DEFAULT '',
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_photo_cand` (`cand_id`),
  KEY `idx_photo_email` (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS `crm_candidate_docs` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `candidate_id` int unsigned NOT NULL,
  `stage_idx` int unsigned NOT NULL,
  `doc_name` varchar(160) NOT NULL,
  `file_name` varchar(200) NOT NULL,
  `received` tinyint(1) NOT NULL DEFAULT '1',
  `uploaded_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `candidate_id` (`candidate_id`),
  CONSTRAINT `crm_candidate_docs_ibfk_1` FOREIGN KEY (`candidate_id`) REFERENCES `crm_candidates` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS `crm_candidates` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `position` int unsigned NOT NULL,
  `name` varchar(160) NOT NULL,
  `email` varchar(190) DEFAULT NULL,
  `zone` varchar(160) NOT NULL,
  `stage_idx` int unsigned NOT NULL DEFAULT '0',
  `waiting` tinyint(1) NOT NULL DEFAULT '0',
  `updated_label` varchar(60) NOT NULL DEFAULT '',
  `closed` tinyint(1) NOT NULL DEFAULT '0',
  `closure_note` text,
  `closure_reason` varchar(120) DEFAULT NULL,
  `closed_date` varchar(60) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `first_name` varchar(120) NOT NULL DEFAULT '',
  `last_name` varchar(120) NOT NULL DEFAULT '',
  `phone` varchar(60) NOT NULL DEFAULT '',
  `lead_status` varchar(60) NOT NULL DEFAULT '',
  `source` varchar(120) NOT NULL DEFAULT '',
  `campaign_id` int unsigned DEFAULT NULL,
  `is_manual` tinyint(1) NOT NULL DEFAULT '0',
  `notes_text` text,
  `created_by` varchar(160) NOT NULL DEFAULT '',
  `closed_stage_idx` int DEFAULT NULL,
  `closed_by` varchar(160) NOT NULL DEFAULT '',
  `postal_code` varchar(12) NOT NULL DEFAULT '',
  `stage_changed_at` datetime DEFAULT NULL,
  `gender` varchar(10) NOT NULL DEFAULT '',
  `age_bracket` varchar(10) NOT NULL DEFAULT '',
  `last_activity_at` datetime DEFAULT NULL,
  `auto_archived` tinyint(1) NOT NULL DEFAULT '0',
  `priority` varchar(1) NOT NULL DEFAULT '',
  `person_status` varchar(16) NOT NULL DEFAULT 'contact',
  `converted_at` datetime DEFAULT NULL,
  `converted_by` varchar(160) NOT NULL DEFAULT '',
  `opp_id` int unsigned DEFAULT NULL,
  `lang` char(2) NOT NULL DEFAULT 'fr',
  `lead_at` datetime DEFAULT NULL,
  `localite` varchar(80) NOT NULL DEFAULT '',
  `stage_dates` text,
  `jalons_etat` mediumtext,
  `nouveau_retire` datetime DEFAULT NULL,
  `formule` tinyint unsigned DEFAULT NULL,
  `nl_stop` datetime DEFAULT NULL,
  `nl_choix` varchar(10) DEFAULT NULL,
  `reactive_at` datetime DEFAULT NULL,
  `reactive_motif` varchar(190) DEFAULT NULL,
  `naissance_date` date DEFAULT NULL,
  `naissance_lieu` varchar(120) NOT NULL DEFAULT '',
  `adresse` varchar(255) NOT NULL DEFAULT '',
  `nationalite` varchar(80) NOT NULL DEFAULT '',
  `situation_matrimoniale` varchar(160) NOT NULL DEFAULT '',
  `personne2` text,
  PRIMARY KEY (`id`),
  KEY `idx_crm_candidates_email` (`email`),
  KEY `idx_cand_opp` (`opp_id`),
  KEY `idx_cand_nom` (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS `crm_cd_agenda_slots` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `day_label` varchar(40) NOT NULL,
  `time_label` varchar(12) NOT NULL,
  `day_order` tinyint unsigned NOT NULL,
  `is_booked` tinyint(1) NOT NULL DEFAULT '0',
  `starts_at` datetime DEFAULT NULL,
  `duration_min` smallint unsigned NOT NULL DEFAULT '45',
  `location` varchar(190) NOT NULL DEFAULT '',
  `active` tinyint(1) NOT NULL DEFAULT '1',
  `booked_by` varchar(190) NOT NULL DEFAULT '',
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS `crm_cd_applications` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `candidate_id` int unsigned NOT NULL,
  `parcours` varchar(255) DEFAULT NULL,
  `exp_boul` varchar(40) DEFAULT NULL,
  `dispo` varchar(120) DEFAULT NULL,
  `zone` varchar(120) DEFAULT NULL,
  `apport` int unsigned DEFAULT NULL,
  `need_bank` enum('Oui','Non') DEFAULT NULL,
  `need_subord` enum('Oui','Non') DEFAULT NULL,
  `motivation` text,
  `submitted_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `candidate_id` (`candidate_id`),
  CONSTRAINT `crm_cd_applications_ibfk_1` FOREIGN KEY (`candidate_id`) REFERENCES `crm_cd_candidates` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS `crm_cd_appointments` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `candidate_id` int unsigned NOT NULL,
  `slot_id` int unsigned NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `candidate_id` (`candidate_id`),
  KEY `slot_id` (`slot_id`),
  CONSTRAINT `crm_cd_appointments_ibfk_1` FOREIGN KEY (`candidate_id`) REFERENCES `crm_cd_candidates` (`id`) ON DELETE CASCADE,
  CONSTRAINT `crm_cd_appointments_ibfk_2` FOREIGN KEY (`slot_id`) REFERENCES `crm_cd_agenda_slots` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS `crm_cd_badges` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `code` varchar(40) NOT NULL,
  `name` varchar(80) NOT NULL,
  `icon` varchar(40) NOT NULL,
  `position` tinyint unsigned NOT NULL,
  `locked_hint` varchar(160) NOT NULL,
  `requires_n2` tinyint(1) NOT NULL DEFAULT '0',
  PRIMARY KEY (`id`),
  UNIQUE KEY `code` (`code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS `crm_cd_candidate_badges` (
  `candidate_id` int unsigned NOT NULL,
  `badge_id` int unsigned NOT NULL,
  `earned_label` varchar(80) NOT NULL,
  `earned_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`candidate_id`,`badge_id`),
  KEY `badge_id` (`badge_id`),
  CONSTRAINT `crm_cd_candidate_badges_ibfk_1` FOREIGN KEY (`candidate_id`) REFERENCES `crm_cd_candidates` (`id`) ON DELETE CASCADE,
  CONSTRAINT `crm_cd_candidate_badges_ibfk_2` FOREIGN KEY (`badge_id`) REFERENCES `crm_cd_badges` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS `crm_cd_candidates` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `first_name` varchar(80) NOT NULL,
  `last_name` varchar(80) NOT NULL,
  `email` varchar(190) NOT NULL,
  `password_hash` varchar(255) NOT NULL,
  `age` int unsigned DEFAULT NULL,
  `zone` varchar(120) NOT NULL DEFAULT 'Brabant wallon',
  `level` tinyint unsigned NOT NULL DEFAULT '1',
  `current_step` tinyint unsigned NOT NULL DEFAULT '2',
  `completion` tinyint unsigned NOT NULL DEFAULT '65',
  `applied_on` date DEFAULT NULL,
  `interlocutor` varchar(120) NOT NULL DEFAULT 'Pierre Boseret',
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `lang` char(2) NOT NULL DEFAULT 'fr',
  PRIMARY KEY (`id`),
  UNIQUE KEY `email` (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS `crm_cd_documents` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `position` tinyint unsigned NOT NULL,
  `title` varchar(160) NOT NULL,
  `meta` varchar(160) NOT NULL,
  `status` enum('lu','a_lire','signe') NOT NULL DEFAULT 'a_lire',
  `icon` varchar(40) NOT NULL DEFAULT 'file',
  `requires_n2` tinyint(1) NOT NULL DEFAULT '0',
  `legal_note` varchar(255) DEFAULT NULL,
  `step_position` tinyint unsigned DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS `crm_cd_journey_steps` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `position` tinyint unsigned NOT NULL,
  `name` varchar(80) NOT NULL,
  `subtitle` varchar(80) NOT NULL,
  `is_final` tinyint(1) NOT NULL DEFAULT '0',
  `purpose` text,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS `crm_cd_locations` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(120) NOT NULL,
  `type` enum('shop','available','target') NOT NULL,
  `pos_x` decimal(5,2) NOT NULL,
  `pos_y` decimal(5,2) NOT NULL,
  `open_year` varchar(8) DEFAULT NULL,
  `note` varchar(200) DEFAULT NULL,
  `surface` varchar(20) DEFAULT NULL,
  `dispo` varchar(40) DEFAULT NULL,
  `rent` varchar(40) DEFAULT NULL,
  `lease` varchar(60) DEFAULT NULL,
  `catchment` varchar(120) DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS `crm_cd_opportunities` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `position` tinyint unsigned NOT NULL,
  `city` varchar(80) NOT NULL,
  `spot` varchar(120) NOT NULL,
  `surface` varchar(20) NOT NULL,
  `revenue` varchar(20) NOT NULL,
  `investment` varchar(20) NOT NULL,
  `completion` varchar(20) NOT NULL,
  `status` varchar(40) NOT NULL,
  `kind` enum('avail','dip','signed','works','prospect','open') NOT NULL,
  `on_landing` tinyint(1) NOT NULL DEFAULT '0',
  `photo` varchar(255) DEFAULT NULL,
  `archived` tinyint(1) NOT NULL DEFAULT '0',
  `lat` decimal(9,6) DEFAULT NULL,
  `lng` decimal(9,6) DEFAULT NULL,
  `market_pre_file` varchar(255) DEFAULT NULL,
  `market_full_file` varchar(255) DEFAULT NULL,
  `market_cert_file` varchar(255) DEFAULT NULL,
  `postal_code` varchar(12) NOT NULL DEFAULT '',
  `assigned_candidate_id` int DEFAULT NULL,
  `assigned_at` datetime DEFAULT NULL,
  `nature` varchar(12) NOT NULL DEFAULT 'emplacement',
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS `crm_cd_password_resets` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `candidate_id` int unsigned NOT NULL,
  `code_hash` char(64) NOT NULL,
  `expires_at` datetime NOT NULL,
  `used_at` datetime DEFAULT NULL,
  `attempts` tinyint unsigned NOT NULL DEFAULT '0',
  `request_ip` varchar(45) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `kind` varchar(8) NOT NULL DEFAULT 'code',
  PRIMARY KEY (`id`),
  KEY `idx_cand` (`candidate_id`),
  KEY `idx_code` (`code_hash`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS `crm_cd_video_progress` (
  `candidate_id` int unsigned NOT NULL,
  `video_id` int unsigned NOT NULL,
  `progress` tinyint unsigned NOT NULL DEFAULT '0',
  PRIMARY KEY (`candidate_id`,`video_id`),
  KEY `video_id` (`video_id`),
  CONSTRAINT `crm_cd_video_progress_ibfk_1` FOREIGN KEY (`candidate_id`) REFERENCES `crm_cd_candidates` (`id`) ON DELETE CASCADE,
  CONSTRAINT `crm_cd_video_progress_ibfk_2` FOREIGN KEY (`video_id`) REFERENCES `crm_cd_videos` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS `crm_cd_videos` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `position` tinyint unsigned NOT NULL,
  `title` varchar(140) NOT NULL,
  `duration` varchar(12) NOT NULL,
  `thumb` varchar(80) NOT NULL,
  `requires_n2` tinyint(1) NOT NULL DEFAULT '0',
  `step_position` tinyint unsigned DEFAULT NULL,
  `video_url` varchar(500) DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS `crm_cdn_acces` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `projet_id` int unsigned NOT NULL,
  `appareil` varchar(190) DEFAULT NULL,
  `token_hash` char(64) NOT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `last_seen` datetime DEFAULT NULL,
  `revoque` tinyint(1) NOT NULL DEFAULT '0',
  PRIMARY KEY (`id`),
  UNIQUE KEY `u_token` (`token_hash`),
  KEY `k_projet` (`projet_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS `crm_cdn_events` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `projet_id` int unsigned NOT NULL,
  `point_id` int unsigned DEFAULT NULL,
  `qui` varchar(160) NOT NULL DEFAULT '',
  `quoi` varchar(255) NOT NULL DEFAULT '',
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `k_projet` (`projet_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS `crm_cdn_modele` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `position` int NOT NULL DEFAULT '0',
  `n` int NOT NULL DEFAULT '0',
  `ligne` char(1) NOT NULL DEFAULT 'A',
  `titre` varchar(190) NOT NULL,
  `type` char(1) NOT NULL DEFAULT 'T',
  `j_avant` int DEFAULT NULL,
  `rec_j` text,
  `resp` varchar(12) NOT NULL DEFAULT 'franchise',
  `note` varchar(255) NOT NULL DEFAULT '',
  `description` text,
  `sous` text,
  `liens` text,
  `maj_le` datetime DEFAULT NULL,
  `maj_par` varchar(120) DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS `crm_cdn_notifs` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `projet_id` int unsigned NOT NULL,
  `point_id` int unsigned NOT NULL,
  `kind` varchar(10) NOT NULL,
  `jour` date NOT NULL,
  `texte` varchar(255) NOT NULL DEFAULT '',
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `u_notif` (`point_id`,`kind`,`jour`),
  KEY `k_projet` (`projet_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS `crm_cdn_pieces` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `cible` varchar(8) NOT NULL,
  `cible_id` int unsigned NOT NULL,
  `nom` varchar(190) NOT NULL,
  `mime` varchar(100) NOT NULL,
  `taille` int NOT NULL DEFAULT '0',
  `data` longblob NOT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `created_by` varchar(160) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `k_cible` (`cible`,`cible_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS `crm_cdn_pin_essais` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `ip_hash` char(64) NOT NULL,
  `ok` tinyint(1) NOT NULL DEFAULT '0',
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `k_ip` (`ip_hash`,`created_at`),
  KEY `k_at` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS `crm_cdn_points` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `projet_id` int unsigned NOT NULL,
  `position` int NOT NULL DEFAULT '0',
  `n` int NOT NULL DEFAULT '0',
  `ligne` char(1) NOT NULL DEFAULT 'A',
  `titre` varchar(190) NOT NULL DEFAULT '',
  `type` char(1) NOT NULL DEFAULT 'T',
  `date` date DEFAULT NULL,
  `date_manuelle` tinyint(1) NOT NULL DEFAULT '0',
  `j_avant` int DEFAULT NULL,
  `rec_j` text,
  `resp` varchar(12) NOT NULL DEFAULT 'franchise',
  `statut` varchar(8) NOT NULL DEFAULT 'todo',
  `fait_le` datetime DEFAULT NULL,
  `fait_par` varchar(160) DEFAULT NULL,
  `note` varchar(255) NOT NULL DEFAULT '',
  `description` text,
  `sous` text,
  `liens` text,
  `modele_id` int unsigned DEFAULT NULL,
  `resp_nom` varchar(160) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `k_projet` (`projet_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS `crm_cdn_projets` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `prospect` varchar(190) NOT NULL,
  `opp_id` int DEFAULT NULL,
  `nom` varchar(190) NOT NULL,
  `ouverture` date DEFAULT NULL,
  `consultant` varchar(160) DEFAULT NULL,
  `archive` tinyint(1) NOT NULL DEFAULT '0',
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `created_by` varchar(160) DEFAULT NULL,
  `pin` char(6) DEFAULT NULL,
  `pin_le` datetime DEFAULT NULL,
  `lang` char(2) DEFAULT NULL,
  `contact_email` varchar(190) DEFAULT NULL,
  `contact_tel` varchar(40) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `u_prospect` (`prospect`),
  UNIQUE KEY `u_pin` (`pin`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS `crm_cdn_push` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `projet_id` int unsigned NOT NULL,
  `endpoint` text NOT NULL,
  `endpoint_hash` char(64) NOT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `u_ep` (`endpoint_hash`),
  KEY `k_projet` (`projet_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS `crm_chat_messages` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `chat_email` varchar(190) NOT NULL,
  `sender` enum('consultant','candidat') NOT NULL,
  `sender_name` varchar(120) NOT NULL DEFAULT '',
  `body` text NOT NULL,
  `kind` varchar(24) NOT NULL DEFAULT 'text',
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `read_by_crm` tinyint(1) NOT NULL DEFAULT '0',
  `read_by_candidat` tinyint(1) NOT NULL DEFAULT '0',
  PRIMARY KEY (`id`),
  KEY `idx_chat_email` (`chat_email`,`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS `crm_chat_stage_questions` (
  `stage_idx` int NOT NULL,
  `questions` text NOT NULL,
  PRIMARY KEY (`stage_idx`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS `crm_doc_pdf` (
  `doc_id` int NOT NULL,
  `empreinte` char(40) NOT NULL,
  `pdf` longblob NOT NULL,
  `pages` int NOT NULL DEFAULT '0',
  `octets` int NOT NULL DEFAULT '0',
  `moteur` varchar(40) NOT NULL DEFAULT '',
  `cree_le` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`doc_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS `crm_doc_template_stages` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `template_id` int unsigned NOT NULL,
  `stage_label` varchar(160) NOT NULL,
  `required` tinyint(1) NOT NULL DEFAULT '0',
  `trig` varchar(20) NOT NULL DEFAULT 'manuel',
  `position` int unsigned NOT NULL DEFAULT '0',
  PRIMARY KEY (`id`),
  KEY `idx_crm_tpl_stages_tpl` (`template_id`),
  KEY `idx_crm_tpl_stages_stage` (`stage_label`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS `crm_doc_templates` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `type_id` int unsigned DEFAULT NULL,
  `name` varchar(160) NOT NULL,
  `code` varchar(80) DEFAULT NULL,
  `description` varchar(255) DEFAULT NULL,
  `fmt` varchar(10) NOT NULL DEFAULT 'pdf',
  `active` tinyint(1) NOT NULL DEFAULT '1',
  `body` mediumtext NOT NULL,
  `stage_label` varchar(160) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `annexe_de` int unsigned DEFAULT NULL,
  `annexe_no` tinyint unsigned DEFAULT NULL,
  `piece_exigee` tinyint(1) NOT NULL DEFAULT '0',
  `joint_etude` tinyint(1) NOT NULL DEFAULT '0',
  `body_nl` mediumtext,
  `name_nl` varchar(160) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `type_id` (`type_id`),
  CONSTRAINT `crm_doc_templates_ibfk_1` FOREIGN KEY (`type_id`) REFERENCES `crm_doc_types` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS `crm_doc_termes` (
  `portee` varchar(40) NOT NULL,
  `var_key` varchar(60) NOT NULL,
  `valeur` text NOT NULL,
  `par` varchar(160) NOT NULL DEFAULT '',
  `maj_le` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`portee`,`var_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS `crm_doc_types` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `type_key` varchar(40) NOT NULL,
  `label` varchar(120) NOT NULL,
  `position` int unsigned NOT NULL DEFAULT '0',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_crm_doc_types_key` (`type_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS `crm_doc_valeurs` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `prospect` varchar(160) NOT NULL,
  `var_key` varchar(60) NOT NULL,
  `valeur` text NOT NULL,
  `par` varchar(160) NOT NULL DEFAULT '',
  `maj_le` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_crm_doc_valeurs` (`prospect`,`var_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS `crm_doc_variables` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `template_id` int unsigned NOT NULL,
  `var_key` varchar(60) NOT NULL,
  `label` varchar(160) NOT NULL,
  `source` varchar(40) NOT NULL DEFAULT 'manual',
  `required` tinyint(1) NOT NULL DEFAULT '0',
  `position` int unsigned NOT NULL DEFAULT '0',
  `default_value` varchar(500) DEFAULT NULL,
  `default_value_nl` varchar(500) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `template_id` (`template_id`),
  CONSTRAINT `crm_doc_variables_ibfk_1` FOREIGN KEY (`template_id`) REFERENCES `crm_doc_templates` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS `crm_documents` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `type_id` int unsigned DEFAULT NULL,
  `template_id` int unsigned DEFAULT NULL,
  `name` varchar(200) NOT NULL,
  `prospect` varchar(200) DEFAULT NULL,
  `stage_label` varchar(160) DEFAULT NULL,
  `status` enum('brouillon','genere','envoye','signe') NOT NULL DEFAULT 'genere',
  `body` mediumtext NOT NULL,
  `created_by` varchar(160) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `file_path` varchar(255) DEFAULT NULL,
  `mime` varchar(100) DEFAULT NULL,
  `source_kind` enum('genere','televerse') NOT NULL DEFAULT 'genere',
  `ai_summary` mediumtext,
  `ai_fields` mediumtext,
  `ai_alerts` mediumtext,
  `ai_model` varchar(80) DEFAULT NULL,
  `ai_at` timestamp NULL DEFAULT NULL,
  `piece` varchar(40) DEFAULT NULL,
  `lang` char(2) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_crm_documents_type` (`type_id`),
  KEY `idx_crm_documents_prospect` (`prospect`),
  KEY `idx_crm_documents_created` (`created_at`),
  KEY `template_id` (`template_id`),
  KEY `idx_doc_pros_nom` (`prospect`,`name`),
  CONSTRAINT `crm_documents_ibfk_1` FOREIGN KEY (`type_id`) REFERENCES `crm_doc_types` (`id`) ON DELETE SET NULL,
  CONSTRAINT `crm_documents_ibfk_2` FOREIGN KEY (`template_id`) REFERENCES `crm_doc_templates` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS `crm_erased` (
  `email_sha` char(64) NOT NULL,
  `erased_at` datetime NOT NULL,
  PRIMARY KEY (`email_sha`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS `crm_expansion_agences` (
  `expansion_id` int unsigned NOT NULL,
  `contact_id` int unsigned NOT NULL,
  `agence_id` int unsigned NOT NULL,
  `statut` varchar(12) NOT NULL DEFAULT '',
  `sms` varchar(12) DEFAULT NULL,
  `envoye_le` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `par` varchar(160) NOT NULL DEFAULT '',
  `relance_le` datetime DEFAULT NULL,
  PRIMARY KEY (`expansion_id`,`contact_id`),
  KEY `contact_id` (`contact_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS `crm_expansion_retours` (
  `msg_id` int unsigned NOT NULL,
  `expansion_id` int unsigned DEFAULT NULL,
  `etat` varchar(10) NOT NULL DEFAULT '',
  `maj_le` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `par` varchar(160) NOT NULL DEFAULT '',
  PRIMARY KEY (`msg_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS `crm_expansions` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `nom` varchar(160) NOT NULL,
  `commune` varchar(120) NOT NULL DEFAULT '',
  `cp` varchar(10) NOT NULL DEFAULT '',
  `lat` decimal(9,6) DEFAULT NULL,
  `lng` decimal(9,6) DEFAULT NULL,
  `lang` char(2) NOT NULL DEFAULT 'fr',
  `rayon_km` smallint unsigned NOT NULL DEFAULT '15',
  `opp_id` int unsigned DEFAULT NULL,
  `score` decimal(6,1) DEFAULT NULL,
  `ca` decimal(12,0) DEFAULT NULL,
  `source` varchar(20) NOT NULL DEFAULT 'manuel',
  `mail` json DEFAULT NULL,
  `pub` json DEFAULT NULL,
  `meta` json DEFAULT NULL,
  `meta_statut` varchar(40) DEFAULT NULL,
  `meta_erreur` varchar(600) DEFAULT NULL,
  `meta_lu_le` datetime DEFAULT NULL,
  `campaign_id` int unsigned DEFAULT NULL,
  `archive` tinyint(1) NOT NULL DEFAULT '0',
  `cree_par` varchar(160) NOT NULL DEFAULT '',
  `cree_le` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `maj_le` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `cand_id` bigint unsigned DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `opp_id` (`opp_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS `crm_fl_geo_cache` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `query` varchar(190) NOT NULL,
  `lat` decimal(9,6) DEFAULT NULL,
  `lng` decimal(9,6) DEFAULT NULL,
  `ok` tinyint(1) NOT NULL DEFAULT '0',
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_fl_geo_query` (`query`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS `crm_fl_leads` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `first_name` varchar(120) NOT NULL,
  `last_name` varchar(120) NOT NULL,
  `email` varchar(190) NOT NULL,
  `phone` varchar(60) DEFAULT NULL,
  `message` text,
  `zone` varchar(160) DEFAULT NULL,
  `zone_wish` varchar(160) DEFAULT NULL,
  `source` varchar(60) NOT NULL DEFAULT 'franchise-landing',
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `lang` char(2) NOT NULL DEFAULT 'fr',
  PRIMARY KEY (`id`),
  KEY `email` (`email`),
  KEY `created_at` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS `crm_fl_meta_leads` (
  `leadgen_id` varchar(40) NOT NULL,
  `status` varchar(20) NOT NULL DEFAULT 'recu',
  `via` varchar(10) NOT NULL DEFAULT 'webhook',
  `form_id` varchar(40) DEFAULT NULL,
  `form_name` varchar(255) DEFAULT NULL,
  `campaign_name` varchar(255) DEFAULT NULL,
  `ad_name` varchar(255) DEFAULT NULL,
  `platform` varchar(20) DEFAULT NULL,
  `name` varchar(200) DEFAULT NULL,
  `email` varchar(190) DEFAULT NULL,
  `phone` varchar(40) DEFAULT NULL,
  `error` text,
  `created_time` datetime DEFAULT NULL,
  `received_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `locked_at` datetime DEFAULT NULL,
  `processed_at` datetime DEFAULT NULL,
  `reponses` mediumtext,
  `lecteur_v` tinyint unsigned DEFAULT NULL,
  `brut` mediumtext,
  PRIMARY KEY (`leadgen_id`),
  KEY `idx_fl_meta_received` (`received_at`),
  KEY `idx_fl_meta_statut` (`status`,`form_id`),
  KEY `idx_fl_meta_email` (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS `crm_fl_photos` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `position` int unsigned NOT NULL DEFAULT '0',
  `src` varchar(255) NOT NULL,
  `tint` varchar(20) DEFAULT NULL,
  `img_w` varchar(10) DEFAULT NULL,
  `title_fr` varchar(160) NOT NULL,
  `sub_fr` varchar(200) DEFAULT NULL,
  `title_nl` varchar(160) DEFAULT NULL,
  `sub_nl` varchar(200) DEFAULT NULL,
  `active` tinyint(1) NOT NULL DEFAULT '1',
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS `crm_fl_videos` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `position` int unsigned NOT NULL DEFAULT '0',
  `url` varchar(500) DEFAULT NULL,
  `title_fr` varchar(160) NOT NULL,
  `sub_fr` varchar(200) DEFAULT NULL,
  `title_nl` varchar(160) DEFAULT NULL,
  `sub_nl` varchar(200) DEFAULT NULL,
  `active` tinyint(1) NOT NULL DEFAULT '1',
  `portrait` tinyint(1) NOT NULL DEFAULT '0',
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS `crm_fmt_formateurs` (
  `id` int NOT NULL AUTO_INCREMENT,
  `nom` varchar(190) NOT NULL,
  `email` varchar(190) DEFAULT NULL,
  `token` char(32) NOT NULL,
  `cree_le` datetime NOT NULL,
  `envoye_le` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_fmt_form_nom` (`nom`),
  UNIQUE KEY `uq_fmt_form_tok` (`token`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS `crm_fmt_photos` (
  `id` int NOT NULL AUTO_INCREMENT,
  `prospect` varchar(190) NOT NULL,
  `bloc` tinyint NOT NULL,
  `mime` varchar(40) NOT NULL,
  `data` mediumblob NOT NULL,
  `cree_le` datetime NOT NULL,
  PRIMARY KEY (`id`),
  KEY `k_fmt_photo` (`prospect`,`bloc`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS `crm_fmt_suivis` (
  `prospect` varchar(190) NOT NULL,
  `token` char(32) NOT NULL,
  `ajoute` tinyint(1) NOT NULL DEFAULT '0',
  `cree_le` datetime NOT NULL,
  PRIMARY KEY (`prospect`),
  UNIQUE KEY `uq_fmt_suivi_tok` (`token`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS `crm_fmt_validations` (
  `id` int NOT NULL AUTO_INCREMENT,
  `prospect` varchar(190) NOT NULL,
  `bloc` tinyint NOT NULL,
  `formateur` varchar(190) NOT NULL,
  `items` mediumtext,
  `du` date DEFAULT NULL,
  `au` date DEFAULT NULL,
  `heures` varchar(20) DEFAULT NULL,
  `lieu` varchar(190) DEFAULT NULL,
  `commentaire` text,
  `sig_formateur` mediumtext,
  `sig_candidat` mediumtext,
  `valide_le` datetime NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_fmt_val` (`prospect`,`bloc`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS `crm_followup_logs` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `candidate` varchar(160) NOT NULL,
  `stage_idx` smallint NOT NULL,
  `stage_label` varchar(160) NOT NULL DEFAULT '',
  `event` varchar(30) NOT NULL,
  `reminder_no` smallint NOT NULL DEFAULT '0',
  `trigger_by` varchar(20) NOT NULL DEFAULT 'auto',
  `entered_at` datetime DEFAULT NULL,
  `payload` text,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_fu_once` (`candidate`,`stage_idx`,`event`,`reminder_no`,`entered_at`),
  KEY `idx_fu_cand` (`candidate`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS `crm_form_answers` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `form_id` int unsigned NOT NULL,
  `field_id` int unsigned NOT NULL,
  `email` varchar(190) NOT NULL,
  `value` text,
  `submitted_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_answer` (`form_id`,`field_id`,`email`),
  KEY `idx_answers_email` (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS `crm_form_fields` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `form_id` int unsigned NOT NULL,
  `position` int unsigned NOT NULL DEFAULT '0',
  `label` varchar(255) NOT NULL,
  `ftype` varchar(20) NOT NULL DEFAULT 'text',
  `options` text,
  `required` tinyint(1) NOT NULL DEFAULT '0',
  `help` varchar(255) NOT NULL DEFAULT '',
  `points` text,
  PRIMARY KEY (`id`),
  KEY `idx_form_fields_form` (`form_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS `crm_form_score_queue` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `form_id` int unsigned NOT NULL,
  `email` varchar(190) NOT NULL,
  `source` varchar(80) NOT NULL DEFAULT 'Espace candidat',
  `queued_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_score_queue` (`form_id`,`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS `crm_form_tokens` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `form_id` int unsigned NOT NULL,
  `email` varchar(190) NOT NULL,
  `candidate` varchar(190) NOT NULL DEFAULT '',
  `token_hash` char(64) NOT NULL,
  `expires_at` datetime NOT NULL,
  `used_at` datetime DEFAULT NULL,
  `created_by` varchar(160) NOT NULL DEFAULT '',
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `opened_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_form_tok` (`token_hash`),
  KEY `idx_form_tok_email` (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS `crm_forms` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `position` int unsigned NOT NULL DEFAULT '0',
  `name` varchar(160) NOT NULL,
  `intro` varchar(500) NOT NULL DEFAULT '',
  `archived` tinyint(1) NOT NULL DEFAULT '0',
  `created_by` varchar(160) NOT NULL DEFAULT '',
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS `crm_gd_equipe` (
  `id` int NOT NULL AUTO_INCREMENT,
  `prospect` varchar(190) NOT NULL,
  `nom` varchar(190) NOT NULL,
  `profil` varchar(20) NOT NULL DEFAULT 'vendeur',
  `valide_le` date DEFAULT NULL,
  `valide_par` varchar(160) DEFAULT NULL,
  `cree_le` datetime NOT NULL,
  PRIMARY KEY (`id`),
  KEY `k_gd_eq` (`prospect`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS `crm_gd_rappels` (
  `prospect` varchar(190) NOT NULL,
  `item` varchar(60) NOT NULL,
  `echeance` date NOT NULL,
  `envoye_le` datetime NOT NULL,
  PRIMARY KEY (`prospect`,`item`,`echeance`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS `crm_gd_recyclages` (
  `id` int NOT NULL AUTO_INCREMENT,
  `prospect` varchar(190) NOT NULL,
  `item` varchar(60) NOT NULL,
  `le` date NOT NULL,
  `reussi` tinyint(1) NOT NULL DEFAULT '1',
  `par` varchar(160) DEFAULT NULL,
  `com` varchar(500) DEFAULT NULL,
  `cree_le` datetime NOT NULL,
  PRIMARY KEY (`id`),
  KEY `k_gd_rec` (`prospect`,`item`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS `crm_geo_cache` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `query` varchar(190) NOT NULL,
  `lat` decimal(9,6) DEFAULT NULL,
  `lng` decimal(9,6) DEFAULT NULL,
  `ok` tinyint(1) NOT NULL DEFAULT '0',
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_geo_query` (`query`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS `crm_i18n` (
  `i18n_key` varchar(80) NOT NULL,
  `value_fr` text NOT NULL,
  `value_nl` text NOT NULL,
  `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`i18n_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS `crm_immersion_days` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `candidate` varchar(190) NOT NULL,
  `day_date` date NOT NULL,
  `opp_id` int unsigned DEFAULT NULL,
  `spot_label` varchar(190) NOT NULL DEFAULT '',
  `created_by` varchar(160) NOT NULL DEFAULT '',
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_imm_day_cand` (`candidate`),
  KEY `idx_imm_day_date` (`day_date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS `crm_immersion_evals` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `day_id` int unsigned NOT NULL,
  `host_name` varchar(190) NOT NULL,
  `host_role` varchar(120) NOT NULL DEFAULT '',
  `host_email` varchar(190) NOT NULL,
  `token_hash` char(64) NOT NULL,
  `expires_at` datetime NOT NULL,
  `sent_at` datetime DEFAULT NULL,
  `arrivee` varchar(5) NOT NULL DEFAULT '',
  `depart` varchar(5) NOT NULL DEFAULT '',
  `q1` tinyint unsigned DEFAULT NULL,
  `q2` tinyint unsigned DEFAULT NULL,
  `q3` tinyint unsigned DEFAULT NULL,
  `q4` tinyint unsigned DEFAULT NULL,
  `q5` tinyint unsigned DEFAULT NULL,
  `score` tinyint unsigned DEFAULT NULL,
  `decision` varchar(6) NOT NULL DEFAULT '',
  `justification` text,
  `verbatim` text,
  `a_creuser` text,
  `piece_jointe` varchar(255) NOT NULL DEFAULT '',
  `submitted_at` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_imm_ev_day` (`day_id`),
  KEY `idx_imm_ev_tok` (`token_hash`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS `crm_legal_docs` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `categorie` varchar(16) NOT NULL DEFAULT 'autre',
  `nom` varchar(190) NOT NULL,
  `fichier_nom` varchar(190) DEFAULT NULL,
  `mime` varchar(100) DEFAULT NULL,
  `taille` int unsigned DEFAULT NULL,
  `data` longblob,
  `date_doc` date DEFAULT NULL,
  `expire_le` date DEFAULT NULL,
  `rappel_jours` smallint unsigned NOT NULL DEFAULT '30',
  `annexe_code` varchar(40) DEFAULT NULL,
  `template_file_id` int unsigned DEFAULT NULL,
  `contrat_annexe` tinyint unsigned DEFAULT NULL,
  `contrat_tf_id` int unsigned DEFAULT NULL,
  `notes` text,
  `par` varchar(160) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `nom_nl` varchar(190) DEFAULT NULL,
  `fichier_nl_nom` varchar(190) DEFAULT NULL,
  `mime_nl` varchar(100) DEFAULT NULL,
  `taille_nl` int unsigned DEFAULT NULL,
  `data_nl` longblob,
  `template_file_nl_id` int unsigned DEFAULT NULL,
  `contrat_tf_nl_id` int unsigned DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS `crm_loc` (
  `crm_loc_id` char(36) NOT NULL,
  `crm_loc_code` varchar(60) NOT NULL DEFAULT '',
  `crm_loc_nom` varchar(160) NOT NULL DEFAULT '',
  `crm_loc_statut` varchar(40) NOT NULL DEFAULT 'prospect',
  `crm_loc_candidat_id` varchar(160) DEFAULT NULL,
  `crm_loc_responsable` varchar(160) DEFAULT NULL,
  `crm_loc_opp_id` int DEFAULT NULL,
  `crm_loc_adresse` varchar(190) DEFAULT NULL,
  `crm_loc_code_postal` varchar(12) DEFAULT NULL,
  `crm_loc_ville` varchar(120) DEFAULT NULL,
  `crm_loc_pays` varchar(4) NOT NULL DEFAULT 'BE',
  `crm_loc_latitude` decimal(9,5) DEFAULT NULL,
  `crm_loc_longitude` decimal(9,5) DEFAULT NULL,
  `crm_loc_zone_type` varchar(40) DEFAULT NULL,
  `crm_loc_zone_habitants` int DEFAULT NULL,
  `crm_loc_flux_pietons` int DEFAULT NULL,
  `crm_loc_parking` tinyint(1) NOT NULL DEFAULT '0',
  `crm_loc_concurrents_500m` int DEFAULT NULL,
  `crm_loc_surface_totale_m2` decimal(12,2) DEFAULT NULL,
  `crm_loc_surface_vente_m2` decimal(12,2) DEFAULT NULL,
  `crm_loc_surface_reserve_m2` decimal(12,2) DEFAULT NULL,
  `crm_loc_terrasse_m2` decimal(12,2) DEFAULT NULL,
  `crm_loc_module_cafe` tinyint(1) NOT NULL DEFAULT '0',
  `crm_loc_module_producteur` tinyint(1) NOT NULL DEFAULT '0',
  `crm_loc_etat_local` varchar(20) DEFAULT NULL,
  `crm_loc_hauteur_plafond_m` decimal(12,2) DEFAULT NULL,
  `crm_loc_vitrine_ml` decimal(12,2) DEFAULT NULL,
  `crm_loc_puissance_elec_kva` decimal(12,2) DEFAULT NULL,
  `crm_loc_evacuation_ok` tinyint(1) NOT NULL DEFAULT '0',
  `crm_loc_extraction_ok` tinyint(1) NOT NULL DEFAULT '0',
  `crm_loc_loyer_mensuel` decimal(12,2) DEFAULT NULL,
  `crm_loc_charges_mensuelles` decimal(12,2) DEFAULT NULL,
  `crm_loc_garantie_locative` decimal(12,2) DEFAULT NULL,
  `crm_loc_bail_type` varchar(40) DEFAULT NULL,
  `crm_loc_bail_debut` date DEFAULT NULL,
  `crm_loc_bail_duree_mois` int DEFAULT NULL,
  `crm_loc_indexation_pct` decimal(5,2) DEFAULT NULL,
  `crm_loc_droit_au_bail` decimal(12,2) DEFAULT NULL,
  `crm_loc_pas_de_porte` decimal(12,2) DEFAULT NULL,
  `crm_loc_benchmark_source` varchar(40) NOT NULL DEFAULT 'reseau_moyen',
  `crm_loc_benchmark_ref` varchar(60) DEFAULT NULL,
  `crm_loc_ca_m2_vente` decimal(12,2) DEFAULT NULL,
  `crm_loc_ticket_moyen` decimal(12,2) DEFAULT NULL,
  `crm_loc_clients_jour` int DEFAULT NULL,
  `crm_loc_jours_ouverture_an` int DEFAULT NULL,
  `crm_loc_ca_annuel_plan` decimal(12,2) DEFAULT NULL,
  `crm_loc_ca_rampe_mois` int DEFAULT NULL,
  `crm_loc_saisonnalite` text,
  `crm_loc_apport_candidat` decimal(12,2) DEFAULT NULL,
  `crm_loc_date_ouverture_cible` date DEFAULT NULL,
  `crm_loc_date_signature_bail` date DEFAULT NULL,
  `crm_loc_date_debut_travaux` date DEFAULT NULL,
  `crm_loc_date_debut_formation` date DEFAULT NULL,
  `crm_loc_formation_option` varchar(40) DEFAULT NULL,
  `crm_loc_date_ouverture_reelle` date DEFAULT NULL,
  `crm_loc_food_cost_pct` decimal(12,2) DEFAULT NULL,
  `crm_loc_emballage_pct` decimal(12,2) DEFAULT NULL,
  `crm_loc_energie_pct` decimal(12,2) DEFAULT NULL,
  `crm_loc_royalties_pct` decimal(12,2) DEFAULT NULL,
  `crm_loc_marketing_pct` decimal(12,2) DEFAULT NULL,
  `crm_loc_maintenance_pct` decimal(12,2) DEFAULT NULL,
  `crm_loc_assurances_pct` decimal(12,2) DEFAULT NULL,
  `crm_loc_autres_pct` decimal(12,2) DEFAULT NULL,
  `crm_loc_personnel_pct` decimal(12,2) DEFAULT NULL,
  `crm_loc_credit_taux` decimal(12,2) DEFAULT NULL,
  `crm_loc_credit_duree_mois` decimal(12,2) DEFAULT NULL,
  `crm_loc_leasing_taux` decimal(12,2) DEFAULT NULL,
  `crm_loc_leasing_duree_mois` decimal(12,2) DEFAULT NULL,
  `crm_loc_apport_credit_pct` decimal(12,2) DEFAULT NULL,
  `crm_loc_apport_leasing_pct` decimal(12,2) DEFAULT NULL,
  `crm_loc_pret_marque_pct` decimal(12,2) DEFAULT NULL,
  `crm_loc_pret_marque_taux` decimal(12,2) DEFAULT NULL,
  `crm_loc_pret_marque_duree_mois` decimal(12,2) DEFAULT NULL,
  `crm_loc_ligne_credit_pct` decimal(12,2) DEFAULT NULL,
  `crm_loc_provision_pct` decimal(12,2) DEFAULT NULL,
  `crm_loc_plafond_endettement` decimal(12,2) DEFAULT NULL,
  `crm_loc_investissement_total` decimal(14,2) DEFAULT NULL,
  `crm_loc_apport_exige` decimal(14,2) DEFAULT NULL,
  `crm_loc_pret_marque` decimal(14,2) DEFAULT NULL,
  `crm_loc_credit_montant` decimal(14,2) DEFAULT NULL,
  `crm_loc_leasing_montant` decimal(14,2) DEFAULT NULL,
  `crm_loc_charge_mensuelle` decimal(14,2) DEFAULT NULL,
  `crm_loc_taux_endettement` decimal(14,2) DEFAULT NULL,
  `crm_loc_scenario_publie_at` datetime DEFAULT NULL,
  `crm_loc_updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `crm_loc_updated_by` varchar(160) DEFAULT NULL,
  PRIMARY KEY (`crm_loc_id`),
  UNIQUE KEY `uq_crm_loc_code` (`crm_loc_code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS `crm_loc_files` (
  `crm_loc_file_id` int unsigned NOT NULL AUTO_INCREMENT,
  `crm_loc_file_loc_id` char(36) NOT NULL,
  `crm_loc_file_key` varchar(80) NOT NULL DEFAULT '',
  `crm_loc_file_name` varchar(190) NOT NULL,
  `crm_loc_file_path` varchar(255) NOT NULL,
  `crm_loc_file_size` int unsigned NOT NULL DEFAULT '0',
  `crm_loc_file_created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`crm_loc_file_id`),
  KEY `idx_locfile_loc` (`crm_loc_file_loc_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS `crm_loc_fournisseurs` (
  `crm_loc_fou_id` int unsigned NOT NULL AUTO_INCREMENT,
  `crm_loc_fou_loc_id` char(36) NOT NULL,
  `crm_loc_fou_corps` varchar(60) NOT NULL,
  `crm_loc_fou_entreprise` varchar(160) DEFAULT NULL,
  `crm_loc_fou_contact` varchar(160) DEFAULT NULL,
  `crm_loc_fou_tel` varchar(60) DEFAULT NULL,
  `crm_loc_fou_email` varchar(190) DEFAULT NULL,
  `crm_loc_fou_devis_recu` tinyint(1) NOT NULL DEFAULT '0',
  `crm_loc_fou_notes` text,
  PRIMARY KEY (`crm_loc_fou_id`),
  UNIQUE KEY `uq_fou` (`crm_loc_fou_loc_id`,`crm_loc_fou_corps`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS `crm_loc_overrides` (
  `crm_loc_ovr_loc_id` char(36) NOT NULL,
  `crm_loc_ovr_key` varchar(80) NOT NULL,
  `crm_loc_ovr_valeur` decimal(14,2) NOT NULL,
  `crm_loc_ovr_unit` varchar(4) NOT NULL DEFAULT 'eur',
  `crm_loc_ovr_source` varchar(12) NOT NULL DEFAULT 'devis',
  `crm_loc_ovr_note` varchar(190) DEFAULT NULL,
  `crm_loc_ovr_updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `crm_loc_ovr_devis_no` varchar(80) DEFAULT NULL,
  `crm_loc_ovr_fournisseur` varchar(160) DEFAULT NULL,
  PRIMARY KEY (`crm_loc_ovr_loc_id`,`crm_loc_ovr_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS `crm_loc_postes` (
  `crm_loc_pos_id` int unsigned NOT NULL AUTO_INCREMENT,
  `crm_loc_pos_loc_id` char(36) NOT NULL,
  `crm_loc_pos_poste` varchar(60) NOT NULL,
  `crm_loc_pos_apport_pct` decimal(5,2) DEFAULT NULL,
  `crm_loc_pos_confrontable` tinyint(1) DEFAULT NULL,
  PRIMARY KEY (`crm_loc_pos_id`),
  UNIQUE KEY `uq_pos` (`crm_loc_pos_loc_id`,`crm_loc_pos_poste`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS `crm_loc_prix_m2` (
  `crm_loc_pm2_id` int unsigned NOT NULL AUTO_INCREMENT,
  `crm_loc_pm2_loc_id` char(36) NOT NULL,
  `crm_loc_pm2_ouvrage` varchar(60) NOT NULL,
  `crm_loc_pm2_prix_net` decimal(12,2) NOT NULL,
  PRIMARY KEY (`crm_loc_pm2_id`),
  UNIQUE KEY `uq_pm2` (`crm_loc_pm2_loc_id`,`crm_loc_pm2_ouvrage`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS `crm_loc_ref` (
  `crm_loc_ref_id` tinyint NOT NULL,
  `crm_loc_ref_food_cost_pct` decimal(12,2) NOT NULL DEFAULT '0.00',
  `crm_loc_ref_emballage_pct` decimal(12,2) NOT NULL DEFAULT '0.00',
  `crm_loc_ref_energie_pct` decimal(12,2) NOT NULL DEFAULT '0.00',
  `crm_loc_ref_royalties_pct` decimal(12,2) NOT NULL DEFAULT '0.00',
  `crm_loc_ref_marketing_pct` decimal(12,2) NOT NULL DEFAULT '0.00',
  `crm_loc_ref_maintenance_pct` decimal(12,2) NOT NULL DEFAULT '0.00',
  `crm_loc_ref_assurances_pct` decimal(12,2) NOT NULL DEFAULT '0.00',
  `crm_loc_ref_autres_pct` decimal(12,2) NOT NULL DEFAULT '0.00',
  `crm_loc_ref_personnel_pct` decimal(12,2) NOT NULL DEFAULT '0.00',
  `crm_loc_ref_credit_taux` decimal(12,2) NOT NULL DEFAULT '0.00',
  `crm_loc_ref_credit_duree_mois` decimal(12,2) NOT NULL DEFAULT '0.00',
  `crm_loc_ref_leasing_taux` decimal(12,2) NOT NULL DEFAULT '0.00',
  `crm_loc_ref_leasing_duree_mois` decimal(12,2) NOT NULL DEFAULT '0.00',
  `crm_loc_ref_apport_credit_pct` decimal(12,2) NOT NULL DEFAULT '0.00',
  `crm_loc_ref_apport_leasing_pct` decimal(12,2) NOT NULL DEFAULT '0.00',
  `crm_loc_ref_pret_marque_pct` decimal(12,2) NOT NULL DEFAULT '0.00',
  `crm_loc_ref_pret_marque_taux` decimal(12,2) NOT NULL DEFAULT '0.00',
  `crm_loc_ref_pret_marque_duree_mois` decimal(12,2) NOT NULL DEFAULT '0.00',
  `crm_loc_ref_ligne_credit_pct` decimal(12,2) NOT NULL DEFAULT '0.00',
  `crm_loc_ref_provision_pct` decimal(12,2) NOT NULL DEFAULT '0.00',
  `crm_loc_ref_plafond_endettement` decimal(12,2) NOT NULL DEFAULT '0.00',
  `crm_loc_ref_formation_option` varchar(40) NOT NULL DEFAULT 'A_parcours_paye',
  `crm_loc_ref_formation_cout` decimal(12,2) NOT NULL DEFAULT '30000.00',
  `crm_loc_ref_formation_dette_pct` decimal(5,2) NOT NULL DEFAULT '100.00',
  `crm_loc_ref_updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `crm_loc_ref_updated_by` varchar(160) DEFAULT NULL,
  PRIMARY KEY (`crm_loc_ref_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS `crm_loc_ref_four_choix` (
  `crm_loc_refc_corps` varchar(60) NOT NULL,
  `crm_loc_refc_nom` varchar(160) NOT NULL,
  PRIMARY KEY (`crm_loc_refc_corps`,`crm_loc_refc_nom`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS `crm_loc_ref_fournisseurs` (
  `crm_loc_reff_corps` varchar(60) NOT NULL,
  `crm_loc_reff_libelle` varchar(160) NOT NULL,
  `crm_loc_reff_entreprise` varchar(160) DEFAULT NULL,
  `crm_loc_reff_reference` varchar(190) DEFAULT NULL,
  PRIMARY KEY (`crm_loc_reff_corps`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS `crm_loc_ref_lignes` (
  `crm_loc_refl_id` int unsigned NOT NULL AUTO_INCREMENT,
  `crm_loc_refl_poste` varchar(60) NOT NULL,
  `crm_loc_refl_produit` varchar(190) NOT NULL,
  `crm_loc_refl_modele` varchar(160) DEFAULT NULL,
  `crm_loc_refl_fournisseur` varchar(60) DEFAULT NULL,
  `crm_loc_refl_qty` decimal(10,2) NOT NULL DEFAULT '1.00',
  `crm_loc_refl_prix_net` decimal(12,2) NOT NULL,
  PRIMARY KEY (`crm_loc_refl_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS `crm_loc_ref_postes` (
  `crm_loc_refp_code` varchar(60) NOT NULL,
  `crm_loc_refp_libelle` varchar(160) NOT NULL,
  `crm_loc_refp_description` varchar(255) DEFAULT NULL,
  `crm_loc_refp_financement` varchar(20) NOT NULL,
  `crm_loc_refp_apport_pct` decimal(5,2) NOT NULL DEFAULT '20.00',
  `crm_loc_refp_confrontable` tinyint(1) NOT NULL DEFAULT '1',
  `crm_loc_refp_module` varchar(20) DEFAULT NULL,
  `crm_loc_refp_brut` decimal(12,2) NOT NULL DEFAULT '0.00',
  `crm_loc_refp_echelle` decimal(6,3) NOT NULL DEFAULT '1.000',
  `crm_loc_refp_position` smallint NOT NULL DEFAULT '0',
  `crm_loc_refp_annexe8` varchar(12) DEFAULT NULL,
  PRIMARY KEY (`crm_loc_refp_code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS `crm_loc_ref_prix_m2` (
  `crm_loc_refm_ouvrage` varchar(60) NOT NULL,
  `crm_loc_refm_libelle` varchar(160) NOT NULL,
  `crm_loc_refm_prix_min` decimal(12,2) NOT NULL,
  `crm_loc_refm_prix_net` decimal(12,2) NOT NULL,
  `crm_loc_refm_surface` varchar(20) NOT NULL,
  `crm_loc_refm_unite` varchar(10) NOT NULL DEFAULT 'm2',
  `crm_loc_refm_fournisseur` varchar(160) DEFAULT NULL,
  `crm_loc_refm_position` smallint NOT NULL DEFAULT '0',
  PRIMARY KEY (`crm_loc_refm_ouvrage`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS `crm_login_log` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `user_id` int unsigned DEFAULT NULL,
  `email` varchar(190) NOT NULL,
  `event` enum('success','failure','logout','reset','reset_requested','reset_failure') NOT NULL,
  `ip` varchar(45) DEFAULT NULL,
  `user_agent` varchar(255) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_crm_login_log_user` (`user_id`),
  KEY `idx_crm_login_log_created` (`created_at`),
  CONSTRAINT `crm_login_log_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `crm_users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS `crm_messages` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `prospect` varchar(200) DEFAULT NULL,
  `direction` enum('sortant','entrant') NOT NULL DEFAULT 'sortant',
  `channel` enum('email','note','sms') NOT NULL DEFAULT 'email',
  `to_addr` varchar(255) DEFAULT NULL,
  `cc_addr` varchar(255) DEFAULT NULL,
  `from_addr` varchar(255) DEFAULT NULL,
  `subject` varchar(255) DEFAULT NULL,
  `body` mediumtext NOT NULL,
  `status` enum('brouillon','envoye','echec','recu') NOT NULL DEFAULT 'brouillon',
  `error` varchar(255) DEFAULT NULL,
  `created_by` varchar(160) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `ext_uid` varchar(255) DEFAULT NULL,
  `read_at` timestamp NULL DEFAULT NULL,
  `hidden` tinyint(1) NOT NULL DEFAULT '0',
  `tags` varchar(255) DEFAULT NULL,
  `sms_id` varchar(40) DEFAULT NULL,
  `sms_statut` varchar(20) DEFAULT NULL,
  `sms_statut_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_crm_messages_prospect` (`prospect`),
  KEY `idx_crm_messages_created` (`created_at`),
  KEY `idx_crm_messages_extuid` (`ext_uid`),
  KEY `idx_sms_id` (`sms_id`),
  KEY `idx_msg_pros_dir` (`prospect`,`direction`,`created_at`),
  KEY `idx_msg_dir_canal` (`direction`,`channel`,`created_at`),
  KEY `idx_msg_to` (`to_addr`(191)),
  KEY `idx_msg_from` (`from_addr`(191))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS `crm_meta_connexion` (
  `cle` varchar(48) NOT NULL,
  `valeur` text NOT NULL,
  `secret` tinyint(1) NOT NULL DEFAULT '0',
  `source` varchar(32) NOT NULL DEFAULT '',
  `maj_le` datetime NOT NULL,
  `par` varchar(120) DEFAULT NULL,
  PRIMARY KEY (`cle`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS `crm_meta_resultat` (
  `expansion_id` int unsigned NOT NULL,
  `jour` date NOT NULL,
  `depense` decimal(10,2) NOT NULL DEFAULT '0.00',
  `impressions` int NOT NULL DEFAULT '0',
  `clics` int NOT NULL DEFAULT '0',
  `prospects` int NOT NULL DEFAULT '0',
  PRIMARY KEY (`expansion_id`,`jour`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS `crm_mo_acces` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `magasin_id` int unsigned NOT NULL,
  `appareil` varchar(190) DEFAULT NULL,
  `token_hash` char(64) NOT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `last_seen` datetime DEFAULT NULL,
  `revoque` tinyint(1) NOT NULL DEFAULT '0',
  PRIMARY KEY (`id`),
  UNIQUE KEY `u_token` (`token_hash`),
  KEY `k_mag` (`magasin_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS `crm_mo_chapitres` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `partie` varchar(16) NOT NULL DEFAULT 'operationnel',
  `nom` varchar(160) NOT NULL,
  `description` text,
  `formations` text,
  `position` int NOT NULL DEFAULT '0',
  `maj_le` datetime DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS `crm_mo_execs` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `magasin_id` int unsigned NOT NULL,
  `procedure_id` int unsigned NOT NULL,
  `version` int NOT NULL DEFAULT '0',
  `poste` varchar(16) NOT NULL DEFAULT '',
  `jour` date NOT NULL,
  `debut` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `fin` datetime DEFAULT NULL,
  `etape` int NOT NULL DEFAULT '0',
  `signe` varchar(120) NOT NULL DEFAULT '',
  `statut` varchar(8) NOT NULL DEFAULT 'encours',
  PRIMARY KEY (`id`),
  KEY `k_jour` (`magasin_id`,`jour`),
  KEY `k_proc` (`procedure_id`,`jour`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS `crm_mo_magasins` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `nom` varchar(120) NOT NULL,
  `store_id` int DEFAULT NULL,
  `pin` char(6) DEFAULT NULL,
  `pin_le` datetime DEFAULT NULL,
  `archive` tinyint(1) NOT NULL DEFAULT '0',
  `cree_le` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `cree_par` varchar(160) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `u_pin` (`pin`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS `crm_mo_medias` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `procedure_id` int unsigned NOT NULL,
  `nom` varchar(190) NOT NULL DEFAULT '',
  `mime` varchar(40) NOT NULL,
  `taille` int NOT NULL DEFAULT '0',
  `data` mediumblob NOT NULL,
  `cree_le` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `cree_par` varchar(160) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `k_proc` (`procedure_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS `crm_mo_pin_essais` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `ip_hash` char(64) NOT NULL,
  `ok` tinyint(1) NOT NULL DEFAULT '0',
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `k_ip` (`ip_hash`,`created_at`),
  KEY `k_at` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS `crm_mo_procedures` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `code` varchar(20) NOT NULL,
  `titre` varchar(190) NOT NULL DEFAULT '',
  `partie` varchar(16) NOT NULL DEFAULT 'operationnel',
  `chapitre_id` int unsigned DEFAULT NULL,
  `objectif` text,
  `qui` varchar(190) NOT NULL DEFAULT '',
  `postes` varchar(120) NOT NULL DEFAULT '',
  `moment` varchar(16) NOT NULL DEFAULT '',
  `heure` varchar(5) NOT NULL DEFAULT '',
  `duree` int DEFAULT NULL,
  `signe_par` varchar(160) NOT NULL DEFAULT '',
  `etapes` mediumtext,
  `formations` text,
  `competence` varchar(160) NOT NULL DEFAULT '',
  `position` int NOT NULL DEFAULT '0',
  `version` int NOT NULL DEFAULT '0',
  `publie` mediumtext,
  `publie_le` datetime DEFAULT NULL,
  `publie_par` varchar(160) DEFAULT NULL,
  `source` varchar(40) NOT NULL DEFAULT 'crm',
  `cree_le` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `maj_le` datetime DEFAULT NULL,
  `maj_par` varchar(160) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `u_code` (`code`),
  KEY `k_chap` (`chapitre_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS `crm_msg_templates` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `canal` varchar(10) NOT NULL DEFAULT 'email',
  `name` varchar(160) NOT NULL,
  `subject` varchar(255) NOT NULL DEFAULT '',
  `body` text NOT NULL,
  `created_by` varchar(160) NOT NULL DEFAULT '',
  `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `uses` int unsigned NOT NULL DEFAULT '0',
  `used_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_msgtpl_canal` (`canal`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS `crm_nl_cache` (
  `cle` varchar(80) NOT NULL,
  `data` mediumtext,
  `at` datetime NOT NULL,
  PRIMARY KEY (`cle`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS `crm_nl_docs` (
  `id` int NOT NULL AUTO_INCREMENT,
  `cle` char(24) NOT NULL,
  `nom` varchar(190) NOT NULL DEFAULT '',
  `mime` varchar(40) NOT NULL,
  `data` mediumblob NOT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_nl_doc` (`cle`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS `crm_nl_editions` (
  `id` int NOT NULL AUTO_INCREMENT,
  `type_id` int NOT NULL,
  `cle` varchar(80) NOT NULL,
  `titre` varchar(190) NOT NULL DEFAULT '',
  `objet` varchar(255) NOT NULL DEFAULT '',
  `date_prevue` date DEFAULT NULL,
  `statut` varchar(16) NOT NULL DEFAULT 'brouillon',
  `blocs` mediumtext,
  `contexte` text,
  `destinataires` mediumtext,
  `envoyee_le` datetime DEFAULT NULL,
  `envoyes` int NOT NULL DEFAULT '0',
  `echecs` int NOT NULL DEFAULT '0',
  `created_by` varchar(120) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_nl_type_cle` (`type_id`,`cle`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS `crm_nl_images` (
  `id` int NOT NULL AUTO_INCREMENT,
  `cle` char(24) NOT NULL,
  `mime` varchar(40) NOT NULL,
  `data` mediumblob NOT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_nl_img` (`cle`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS `crm_nl_interets` (
  `id` int NOT NULL AUTO_INCREMENT,
  `email` varchar(190) NOT NULL,
  `edition_id` int NOT NULL,
  `bloc_id` varchar(24) NOT NULL,
  `cand_name` varchar(190) DEFAULT NULL,
  `at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_nl_interet` (`email`,`edition_id`,`bloc_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS `crm_nl_types` (
  `id` int NOT NULL AUTO_INCREMENT,
  `nom` varchar(160) NOT NULL,
  `icone` varchar(16) NOT NULL DEFAULT '',
  `recurrence` text,
  `pour` text,
  `objet` varchar(255) NOT NULL DEFAULT '',
  `blocs` mediumtext,
  `position` int NOT NULL DEFAULT '0',
  `actif` tinyint(1) NOT NULL DEFAULT '1',
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS `crm_notes` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `candidate_id` int unsigned NOT NULL,
  `position` int unsigned NOT NULL,
  `body` text NOT NULL,
  `is_private` tinyint(1) NOT NULL DEFAULT '0',
  `author` varchar(80) NOT NULL DEFAULT '',
  `date_label` varchar(60) NOT NULL DEFAULT '',
  `stage_idx` int DEFAULT NULL,
  `starred` tinyint(1) NOT NULL DEFAULT '0',
  `note_type` varchar(30) DEFAULT NULL,
  `note_subtype` varchar(30) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_notes_cand_pos` (`candidate_id`,`position`),
  CONSTRAINT `crm_notes_ibfk_1` FOREIGN KEY (`candidate_id`) REFERENCES `crm_candidates` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS `crm_opp_zone` (
  `opp_id` int unsigned NOT NULL,
  `exclusif` tinyint(1) NOT NULL DEFAULT '1',
  `par` varchar(160) NOT NULL DEFAULT '',
  `maj_le` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`opp_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS `crm_opp_zone_cp` (
  `cp` varchar(5) NOT NULL,
  `opp_id` int unsigned NOT NULL,
  `origine` varchar(12) NOT NULL DEFAULT 'manuel',
  `par` varchar(160) NOT NULL DEFAULT '',
  `maj_le` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`cp`),
  KEY `ix_crm_opp_zone_cp_opp` (`opp_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS `crm_password_resets` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `user_id` int unsigned NOT NULL,
  `code_hash` char(64) NOT NULL,
  `expires_at` datetime NOT NULL,
  `used_at` datetime DEFAULT NULL,
  `attempts` tinyint unsigned NOT NULL DEFAULT '0',
  `request_ip` varchar(45) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_user` (`user_id`),
  KEY `idx_code` (`code_hash`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS `crm_proj_files` (
  `id` int NOT NULL AUTO_INCREMENT,
  `opp_id` int NOT NULL DEFAULT '0',
  `dossier` varchar(16) NOT NULL DEFAULT 'autres',
  `nom` varchar(190) NOT NULL,
  `chemin` varchar(120) NOT NULL,
  `mime` varchar(120) NOT NULL DEFAULT 'application/octet-stream',
  `taille` bigint NOT NULL DEFAULT '0',
  `visible` varchar(12) NOT NULL DEFAULT 'equipe',
  `cree_par` varchar(160) NOT NULL DEFAULT '',
  `cree_le` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `envoye_le` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_proj_opp` (`opp_id`,`dossier`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS `crm_proj_meta` (
  `ref` varchar(40) NOT NULL,
  `dossier` varchar(16) DEFAULT NULL,
  `visible` varchar(12) DEFAULT NULL,
  `envoye_le` datetime DEFAULT NULL,
  PRIMARY KEY (`ref`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS `crm_proj_vues` (
  `ref` varchar(40) NOT NULL,
  `vue` varchar(16) NOT NULL,
  `maj_le` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`ref`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS `crm_reminders` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `candidate` varchar(190) NOT NULL,
  `due_at` datetime NOT NULL,
  `reason` varchar(160) NOT NULL DEFAULT '',
  `priority` varchar(1) NOT NULL DEFAULT '',
  `status` varchar(12) NOT NULL DEFAULT 'ouvert',
  `created_by` varchar(160) NOT NULL DEFAULT '',
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `done_at` datetime DEFAULT NULL,
  `done_by` varchar(160) NOT NULL DEFAULT '',
  `zone` varchar(160) NOT NULL DEFAULT '',
  PRIMARY KEY (`id`),
  KEY `idx_reminders_open` (`status`,`due_at`),
  KEY `idx_reminders_cand` (`candidate`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS `crm_reseau_clients` (
  `opp_id` int NOT NULL,
  `clients` int NOT NULL,
  `par` varchar(160) DEFAULT NULL,
  `le` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`opp_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS `crm_reseau_contact` (
  `opp_id` int NOT NULL,
  `proprietaire` varchar(190) DEFAULT NULL,
  `email` varchar(190) DEFAULT NULL,
  `par` varchar(160) DEFAULT NULL,
  `le` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`opp_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS `crm_reseau_statut` (
  `opp_id` int NOT NULL,
  `statut` varchar(12) NOT NULL,
  `par` varchar(160) DEFAULT NULL,
  `le` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`opp_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS `crm_reseau_valid` (
  `cle` varchar(40) NOT NULL,
  `cp` varchar(8) DEFAULT NULL,
  `potentiel` decimal(14,2) DEFAULT NULL,
  `opp_id` int DEFAULT NULL,
  `par` varchar(160) DEFAULT NULL,
  `le` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`cle`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS `crm_scouting_candidate` (
  `id` bigint unsigned NOT NULL,
  `name` varchar(200) NOT NULL,
  `commune` varchar(120) NOT NULL,
  `arrondissement` varchar(60) NOT NULL,
  `province` varchar(60) NOT NULL,
  `lat` decimal(9,6) NOT NULL,
  `lng` decimal(9,6) NOT NULL,
  `households` int unsigned NOT NULL,
  `market` int unsigned NOT NULL,
  `emprise` decimal(5,4) NOT NULL,
  `revenue` int unsigned NOT NULL,
  `score` tinyint unsigned NOT NULL,
  `shops` smallint unsigned NOT NULL,
  `strong` smallint unsigned NOT NULL,
  `revenue_m2` int unsigned NOT NULL,
  `created_at` datetime NOT NULL,
  `zone_json` text,
  `hyp_json` text,
  `terrain_json` text,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS `crm_scouting_competitor` (
  `osm_id` varchar(20) NOT NULL,
  `name` varchar(200) NOT NULL DEFAULT '',
  `commune` varchar(120) NOT NULL DEFAULT '',
  `arrondissement` varchar(60) NOT NULL DEFAULT '',
  `rating` decimal(2,1) DEFAULT NULL,
  `reviews` int unsigned DEFAULT NULL,
  `rating_source` enum('google','manuel') DEFAULT NULL,
  `comment` varchar(200) DEFAULT NULL,
  `updated_at` datetime NOT NULL,
  `place_id` varchar(80) DEFAULT NULL,
  `address` varchar(200) DEFAULT NULL,
  `google_json` mediumtext,
  `google_at` datetime DEFAULT NULL,
  `business_status` varchar(24) DEFAULT NULL,
  `last_review_at` date DEFAULT NULL,
  `type` varchar(16) DEFAULT NULL,
  `force_manuelle` tinyint unsigned DEFAULT NULL,
  `reference` tinyint(1) NOT NULL DEFAULT '0',
  `visite_le` date DEFAULT NULL,
  `terrain` varchar(500) DEFAULT NULL,
  `lat` decimal(9,6) DEFAULT NULL,
  `lng` decimal(9,6) DEFAULT NULL,
  PRIMARY KEY (`osm_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS `crm_scouting_etude` (
  `cle` char(32) NOT NULL,
  `lat` decimal(8,5) NOT NULL,
  `lng` decimal(8,5) NOT NULL,
  `r` int unsigned NOT NULL,
  `fetched_at` datetime NOT NULL,
  `payload` mediumtext NOT NULL,
  PRIMARY KEY (`cle`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS `crm_scouting_population` (
  `ins` char(5) NOT NULL,
  `population` int unsigned NOT NULL,
  `imported_at` datetime NOT NULL,
  PRIMARY KEY (`ins`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS `crm_scouting_tile` (
  `sector` tinyint unsigned NOT NULL,
  `fetched_at` datetime NOT NULL,
  `payload` mediumtext NOT NULL,
  PRIMARY KEY (`sector`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS `crm_settings` (
  `skey` varchar(64) NOT NULL,
  `svalue` text,
  `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`skey`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS `crm_stage_docs` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `stage_id` int unsigned NOT NULL,
  `position` int unsigned NOT NULL,
  `name` varchar(160) NOT NULL,
  `required` tinyint(1) NOT NULL DEFAULT '1',
  PRIMARY KEY (`id`),
  KEY `stage_id` (`stage_id`),
  CONSTRAINT `crm_stage_docs_ibfk_1` FOREIGN KEY (`stage_id`) REFERENCES `crm_stages` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS `crm_stage_files` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `stage_idx` int NOT NULL,
  `name` varchar(200) NOT NULL,
  `file_path` varchar(255) NOT NULL,
  `mime` varchar(100) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `data` longblob,
  `lang` char(2) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_crm_stage_files_idx` (`stage_idx`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS `crm_stage_modules` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `stage_idx` int unsigned NOT NULL,
  `position` int unsigned NOT NULL DEFAULT '0',
  `module_key` varchar(48) NOT NULL,
  `title` varchar(160) NOT NULL,
  `subtitle` varchar(255) DEFAULT NULL,
  `config` text,
  `required` tinyint(1) NOT NULL DEFAULT '0',
  `enabled` tinyint(1) NOT NULL DEFAULT '1',
  `created_by` varchar(160) NOT NULL DEFAULT '',
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_crm_stage_modules_stage` (`stage_idx`,`position`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS `crm_stages` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `position` int unsigned NOT NULL,
  `name` varchar(160) NOT NULL,
  `blocking` tinyint(1) NOT NULL DEFAULT '0',
  `email_subject` varchar(200) NOT NULL DEFAULT '',
  `email_body` text,
  `purpose` text,
  `needs_appointment` tinyint(1) NOT NULL DEFAULT '0',
  `appt_duration_min` int unsigned NOT NULL DEFAULT '60',
  `appt_location` varchar(255) DEFAULT NULL,
  `appt_date` date DEFAULT NULL,
  `duration_days` smallint unsigned DEFAULT NULL,
  `form_button` tinyint(1) NOT NULL DEFAULT '1',
  `fu_config` text,
  `direct_link` tinyint(1) NOT NULL DEFAULT '0',
  `is_bascule` tinyint(1) NOT NULL DEFAULT '0',
  `awaits_candidate` tinyint(1) NOT NULL DEFAULT '0',
  `triggers_dossier_notify` tinyint(1) NOT NULL DEFAULT '0',
  `notify_email` tinyint(1) NOT NULL DEFAULT '1',
  `notify_sms` tinyint(1) NOT NULL DEFAULT '0',
  `notify_whatsapp` tinyint(1) NOT NULL DEFAULT '0',
  `sms_body` text,
  `remind_days` int NOT NULL DEFAULT '0',
  `remind_email` tinyint(1) NOT NULL DEFAULT '1',
  `remind_sms` tinyint(1) NOT NULL DEFAULT '0',
  `remind_whatsapp` tinyint(1) NOT NULL DEFAULT '0',
  `remind_subject` varchar(255) NOT NULL DEFAULT '',
  `remind_body` text,
  `attach_candidate_docs` tinyint(1) NOT NULL DEFAULT '1',
  `attach_stage_files` tinyint(1) NOT NULL DEFAULT '1',
  `attach_next_prep` tinyint(1) NOT NULL DEFAULT '1',
  `owner_ids` varchar(255) DEFAULT NULL,
  `jalons` text,
  `delai_min` smallint DEFAULT NULL,
  `delai_unite` varchar(6) NOT NULL DEFAULT 'jours',
  `delai_depuis` smallint DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS `crm_template_files` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `template_id` int unsigned NOT NULL,
  `name` varchar(200) NOT NULL,
  `file_path` varchar(255) NOT NULL,
  `mime` varchar(100) DEFAULT NULL,
  `position` int unsigned NOT NULL DEFAULT '0',
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `data` longblob,
  `lang` char(2) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_crm_template_files_tpl` (`template_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS `crm_translations` (
  `id` int NOT NULL AUTO_INCREMENT,
  `src_hash` char(40) NOT NULL,
  `lang` char(2) NOT NULL,
  `src` mediumtext NOT NULL,
  `txt` mediumtext NOT NULL,
  `origin` varchar(10) NOT NULL DEFAULT 'ia',
  `updated_by` varchar(160) DEFAULT NULL,
  `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_tr` (`src_hash`,`lang`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS `crm_uploads` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `email` varchar(190) NOT NULL,
  `doc_key` varchar(200) NOT NULL,
  `original` varchar(255) NOT NULL,
  `stored` varchar(255) NOT NULL,
  `size` int unsigned NOT NULL DEFAULT '0',
  `mime` varchar(120) NOT NULL DEFAULT '',
  `uploaded_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_doc` (`email`,`doc_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS `crm_users` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(120) NOT NULL DEFAULT '',
  `email` varchar(190) NOT NULL,
  `password_hash` varchar(255) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `role` enum('admin','consultant') NOT NULL DEFAULT 'consultant',
  `active` tinyint(1) NOT NULL DEFAULT '1',
  `last_login_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_email` (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS `crm_zones` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `position` int unsigned NOT NULL,
  `name` varchar(160) NOT NULL,
  `type` varchar(80) NOT NULL,
  `kind` enum('available','shop','target') NOT NULL,
  `meta` varchar(120) DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS `erp_cles` (
  `cle` varchar(80) NOT NULL,
  `valeur` mediumtext,
  `secret` tinyint(1) NOT NULL DEFAULT '1',
  `indice` varchar(12) DEFAULT NULL,
  `portail` varchar(20) NOT NULL DEFAULT 'commun',
  `integration` varchar(60) DEFAULT NULL,
  `maj_le` datetime NOT NULL,
  `maj_par` varchar(160) DEFAULT NULL,
  PRIMARY KEY (`cle`),
  KEY `idx_erp_cles_portail` (`portail`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

SET FOREIGN_KEY_CHECKS = 1;
