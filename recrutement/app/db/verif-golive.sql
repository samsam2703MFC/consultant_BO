-- ============================================================
-- GO-LIVE — Vérification de la base atelierby_db (phpMyAdmin →
-- onglet SQL → coller → Exécuter). Chaque ligne doit dire OK.
-- ============================================================
USE atelierby_db;

SELECT '1. Tables manquantes' AS controle,
       IFNULL(GROUP_CONCAT(a.t SEPARATOR ', '), 'aucune — OK') AS resultat
FROM (
  SELECT 'cd_agenda_slots' t UNION SELECT 'cd_applications' UNION SELECT 'cd_appointments'
  UNION SELECT 'cd_badges' UNION SELECT 'cd_candidate_badges' UNION SELECT 'cd_candidate_steps'
  UNION SELECT 'cd_candidates' UNION SELECT 'cd_documents' UNION SELECT 'cd_investors'
  UNION SELECT 'cd_journey_steps' UNION SELECT 'cd_locations' UNION SELECT 'cd_opportunities'
  UNION SELECT 'cd_video_progress' UNION SELECT 'cd_videos'
  UNION SELECT 'crm_appointments' UNION SELECT 'crm_candidate_docs' UNION SELECT 'crm_candidates'
  UNION SELECT 'crm_doc_templates' UNION SELECT 'crm_doc_types' UNION SELECT 'crm_doc_variables'
  UNION SELECT 'crm_documents' UNION SELECT 'crm_login_log' UNION SELECT 'crm_messages'
  UNION SELECT 'crm_notes' UNION SELECT 'crm_push_subs' UNION SELECT 'crm_settings'
  UNION SELECT 'crm_stage_docs' UNION SELECT 'crm_stage_files' UNION SELECT 'crm_stages'
  UNION SELECT 'crm_template_files' UNION SELECT 'crm_users' UNION SELECT 'crm_zones'
  UNION SELECT 'fl_leads' UNION SELECT 'fl_photos' UNION SELECT 'fl_videos'
) a
LEFT JOIN information_schema.TABLES it
  ON it.TABLE_SCHEMA = 'atelierby_db' AND it.TABLE_NAME = a.t
WHERE it.TABLE_NAME IS NULL

UNION ALL SELECT '2. Colonnes de migration manquantes',
       IFNULL(GROUP_CONCAT(b.c SEPARATOR ', '), 'aucune — OK')
FROM (
  SELECT 'cd_opportunities.on_landing' c, 'cd_opportunities' tn, 'on_landing' cn
  UNION SELECT 'cd_opportunities.lat', 'cd_opportunities', 'lat'
  UNION SELECT 'cd_opportunities.lng', 'cd_opportunities', 'lng'
  UNION SELECT 'fl_videos.portrait', 'fl_videos', 'portrait'
  UNION SELECT 'fl_leads.zone_wish', 'fl_leads', 'zone_wish'
  UNION SELECT 'crm_candidates.email', 'crm_candidates', 'email'
  UNION SELECT 'crm_messages.read_at', 'crm_messages', 'read_at'
  UNION SELECT 'crm_messages.hidden', 'crm_messages', 'hidden'
  UNION SELECT 'crm_messages.tags', 'crm_messages', 'tags'
  UNION SELECT 'crm_messages.cc_addr (messagerie-cc.sql)', 'crm_messages', 'cc_addr'
) b
LEFT JOIN information_schema.COLUMNS ic
  ON ic.TABLE_SCHEMA = 'atelierby_db' AND ic.TABLE_NAME = b.tn AND ic.COLUMN_NAME = b.cn
WHERE ic.COLUMN_NAME IS NULL

UNION ALL SELECT '3. Parcours candidat (cd_journey_steps)',
  IF((SELECT COUNT(*) FROM cd_journey_steps) > 0, CONCAT('OK — ', (SELECT COUNT(*) FROM cd_journey_steps), ' étapes'), '⚠ VIDE')
UNION ALL SELECT '4. Badges du portail (cd_badges)',
  IF((SELECT COUNT(*) FROM cd_badges) = 9, 'OK — 9 badges', CONCAT('⚠ ', (SELECT COUNT(*) FROM cd_badges)))
UNION ALL SELECT '5. Vidéothèque du portail (cd_videos)',
  IF((SELECT COUNT(*) FROM cd_videos) > 0, CONCAT('OK — ', (SELECT COUNT(*) FROM cd_videos)), '⚠ VIDE')
UNION ALL SELECT '6. Documents du portail (cd_documents)',
  IF((SELECT COUNT(*) FROM cd_documents) > 0, CONCAT('OK — ', (SELECT COUNT(*) FROM cd_documents)), '⚠ VIDE')
UNION ALL SELECT '7. Boutiques du réseau (cd_locations)',
  IF((SELECT COUNT(*) FROM cd_locations) > 0, CONCAT('OK — ', (SELECT COUNT(*) FROM cd_locations)), '⚠ VIDE')
UNION ALL SELECT '8. Emplacements (cd_opportunities)',
  CONCAT('OK — ', (SELECT COUNT(*) FROM cd_opportunities WHERE archived = 0), ' fiches, ',
         (SELECT COUNT(*) FROM cd_opportunities WHERE on_landing = 1 AND archived = 0), ' publiées sur la landing, ',
         (SELECT COUNT(*) FROM cd_opportunities WHERE lat IS NOT NULL), ' avec coordonnées carte')
UNION ALL SELECT '9. Carrousel photos landing (fl_photos)',
  IF((SELECT COUNT(*) FROM fl_photos WHERE active = 1) > 0, CONCAT('OK — ', (SELECT COUNT(*) FROM fl_photos WHERE active = 1), ' visibles'), '⚠ VIDE (section masquée)')
UNION ALL SELECT '10. Vidéos landing (fl_videos)',
  CONCAT((SELECT COUNT(*) FROM fl_videos WHERE active = 1), ' visibles — ',
         (SELECT COUNT(*) FROM fl_videos WHERE active = 1 AND url <> ''), ' avec lien')
UNION ALL SELECT '11. Étapes du CRM (crm_stages)',
  IF((SELECT COUNT(*) FROM crm_stages) > 0, CONCAT('OK — ', (SELECT COUNT(*) FROM crm_stages)), '⚠ VIDE')
UNION ALL SELECT '12. Comptes consultants (crm_users)',
  IF((SELECT COUNT(*) FROM crm_users) > 0, CONCAT('OK — ', (SELECT COUNT(*) FROM crm_users), ' compte(s)'), '⚠ AUCUN — connexion CRM impossible')
UNION ALL SELECT '13. Module Documents (types & modèles)',
  IF((SELECT COUNT(*) FROM crm_doc_types) > 0,
     CONCAT('OK — ', (SELECT COUNT(*) FROM crm_doc_types), ' types · ',
            (SELECT COUNT(*) FROM crm_doc_templates), ' modèle(s) créés dans le CRM'),
     '⚠ types de documents absents (crm_schema.sql)')
UNION ALL SELECT '14. SMTP configuré (envoi des e-mails)',
  IF((SELECT COUNT(*) FROM crm_settings WHERE skey = 'smtp_host' AND svalue <> '') = 1, 'OK', '⚠ NON — aucun e-mail automatique ne partira')
UNION ALL SELECT '15. Adresse du portail (portal_url pour les e-mails)',
  IFNULL((SELECT CONCAT('OK — ', svalue) FROM crm_settings WHERE skey = 'portal_url' AND svalue <> ''), 'non défini — le lien sera déduit du domaine (OK si même domaine)')
UNION ALL SELECT '16. Données de démo restantes',
  IF((SELECT COUNT(*) FROM cd_candidates WHERE first_name = 'Thomas' AND last_name = 'Lambert')
     + (SELECT COUNT(*) FROM crm_candidates WHERE name IN ('Thomas Lemaire','Sophie Marchal','Karim Haddad','Élise Dubois','Marc Ferolli','Nadia Ben Salah','Julien Piret','Amélie Renard')) = 0,
     'aucune — OK', '⚠ candidats de démo présents (voir portal-clean.sql)')
UNION ALL SELECT '17. Encodage de la base',
  IF((SELECT DEFAULT_CHARACTER_SET_NAME FROM information_schema.SCHEMATA WHERE SCHEMA_NAME = 'atelierby_db') = 'utf8mb4', 'OK — utf8mb4', CONCAT('⚠ ', (SELECT DEFAULT_CHARACTER_SET_NAME FROM information_schema.SCHEMATA WHERE SCHEMA_NAME = 'atelierby_db')));
