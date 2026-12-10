-- Charset explicite : le client mysql par défaut est souvent en latin1.
SET NAMES utf8mb4;

-- =============================================================================
-- 008 — Les anciens segments du CRM éteints (10/12/2026)
--
-- La migration 061 les éteint sur une base où le seed 002 est déjà passé ; sur une base neuve, les seeds passent
-- APRÈS les migrations (db/migrate.php) et le 002 les remettrait proposés. Celui-ci passe après lui. La cible
-- « Particuliers » lit désormais les types de clients de la fidélité au Cockpit (ClientTypeService).
-- =============================================================================

UPDATE mar_crm_segment SET is_active = 0
 WHERE code IN ('nouveaux', 'reguliers', 'vip', 'dormants', 'perdus') AND is_active = 1;
