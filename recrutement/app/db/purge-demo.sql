-- L'Atelier By — Purge complète des données de démonstration / mock-up
-- ---------------------------------------------------------------------------
-- À passer UNE FOIS sur la base de production (atelierby_db) avant la mise en
-- service réelle. Supprime toutes les données inventées encore présentes en
-- base ; l'application les remplace ensuite par les données réelles saisies
-- depuis le CRM.
--
-- CONSERVE (vraie configuration, ne pas supprimer) :
--   · crm_stages / crm_stage_docs  — le parcours en 8 étapes et ses documents
--   · crm_doc_types                — les types de documents
--   · crm_users                    — les comptes consultants (voir l'AVERTISSEMENT ci-dessous)
--   · crm_cd_journey_steps / crm_cd_badges — la trame du parcours affichée au candidat
--   · toute donnée saisie depuis le CRM (candidats réels, campagnes, RDV…)
--
-- AVERTISSEMENT MOT DE PASSE : le fichier d'installation crée deux comptes
-- consultants dont le mot de passe ('atelier-crm') est publié dans le dépôt.
-- Changez-les depuis Paramètres → Consultants, ou en SQL :
--   UPDATE crm_users SET password_hash = '<hash bcrypt>' WHERE email = '...';
--
-- Compatible MySQL et MariaDB, rejouable sans erreur.
-- phpMyAdmin : sélectionner atelierby_db → onglet Importer → ce fichier.

USE atelierby_db;

-- ---------------------------------------------------------------------------
-- 1. Espace candidat — persona fictif et contenus de démonstration
-- ---------------------------------------------------------------------------

-- Candidat de démonstration (les tables liées suivent par clés étrangères :
-- étapes personnalisées, badges gagnés, progression vidéo, RDV, candidature).
DELETE FROM crm_cd_candidates WHERE email LIKE '%@example.be' OR email LIKE '%@example.com';

-- Créneaux d'agenda fictifs (« Mardi 8 juillet »…) et réservations associées.
DELETE FROM crm_cd_appointments;
DELETE FROM crm_cd_agenda_slots;

-- Investisseurs anonymisés fictifs (A, B, C).
DELETE FROM crm_cd_investors;

-- Sous-titre daté de la démo sur la première étape du parcours.
UPDATE crm_cd_journey_steps SET subtitle = 'Reçu' WHERE position = 1 AND subtitle = '14 juin';

-- Statuts de lecture pré-cochés : tous les documents repartent « à lire ».
UPDATE crm_cd_documents SET status = 'a_lire' WHERE status <> 'a_lire';

-- ---------------------------------------------------------------------------
-- 2. Chiffres d'affaires, investissements et loyers INVENTÉS
--    Ces montants étaient présentés au candidat comme des projections réelles.
--    On vide les emplacements de démonstration : recréez les vrais depuis le
--    CRM (onglet « Emplacements »), ils réapparaîtront sur la landing et la carte.
-- ---------------------------------------------------------------------------
DELETE FROM crm_cd_opportunities;
DELETE FROM crm_cd_locations;

-- ---------------------------------------------------------------------------
-- 3. CRM — zones de démonstration
--    Les emplacements réels vivent dans crm_cd_opportunities (onglet Emplacements).
-- ---------------------------------------------------------------------------
DELETE FROM crm_zones;

-- ---------------------------------------------------------------------------
-- 4. Contrôle : ce qui reste doit être vide ou réel
-- ---------------------------------------------------------------------------
SELECT 'candidats portail'      AS element, COUNT(*) AS restant FROM crm_cd_candidates
UNION ALL SELECT 'créneaux agenda',        COUNT(*) FROM crm_cd_agenda_slots
UNION ALL SELECT 'investisseurs',          COUNT(*) FROM crm_cd_investors
UNION ALL SELECT 'emplacements (démo)',    COUNT(*) FROM crm_cd_opportunities
UNION ALL SELECT 'localisations carte',    COUNT(*) FROM crm_cd_locations
UNION ALL SELECT 'zones CRM (démo)',       COUNT(*) FROM crm_zones
UNION ALL SELECT 'candidats CRM (réels)',  COUNT(*) FROM crm_candidates
UNION ALL SELECT 'étapes du parcours',     COUNT(*) FROM crm_stages
UNION ALL SELECT 'consultants',            COUNT(*) FROM crm_users;
