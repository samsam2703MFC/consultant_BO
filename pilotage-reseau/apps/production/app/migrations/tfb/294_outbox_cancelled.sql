-- File « boutiques des franchisés » (outbox) :
--  - statut « cancelled » : envoi retiré avant son départ (proforma anulowana : commande archivée sans envoi, supprimée, ou
--    proforma remplacée après une modification). Ce n'est ni une erreur à traiter ni un envoi réussi ;
--  - les PDF de proforma « dead » à cause d'une erreur de programme (date de livraison lue avec un identifiant vide,
--    « expectedShippingDate ») repartent en file, une fois : l'erreur est corrigée. Seulement celles des 14 derniers jours dont
--    la proforma reste à payer et dont la commande est encore ouverte (« Oczekujące » ou « W transporcie »). Les autres restent
--    en erreur dans « Stan wysyłek » : une vieille proforma ne part à la boutique que si une personne clique « Ponów ».
-- Ajouts seulement, rejouable. Rien ne part ici : la file attend Bin/worker_outbox.php (system.auto_send).

SET @o := (SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'outbox');
SET @p := (SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'document_proforma');

SET @sql := IF(@o = 1, 'ALTER TABLE outbox MODIFY status ENUM(''pending'',''processing'',''done'',''failed'',''dead'',''cancelled'') NOT NULL DEFAULT ''pending''', 'DO 0');
PREPARE st FROM @sql;
EXECUTE st;
DEALLOCATE PREPARE st;

SET @sql := IF(@o = 1 AND @p = 1, 'UPDATE outbox o
  JOIN document_proforma p ON p.uuid = CONVERT(JSON_UNQUOTE(JSON_EXTRACT(o.payload_json, ''$.proforma_uuid'')) USING utf8mb4) COLLATE utf8mb4_general_ci
   SET o.status = ''pending'', o.attempts = 0, o.next_try_at = NOW(), o.last_error = NULL, o.locked_at = NULL, o.locked_by = NULL
 WHERE o.type = ''proforma.upload'' AND o.status IN (''dead'', ''pending'') AND o.last_error LIKE ''%expectedShippingDate%''
   AND o.created_at >= NOW() - INTERVAL 14 DAY
   AND p.uuid <> '''' AND LOWER(p.status) NOT IN (''cancelled'', ''paid'', ''archived'')
   AND EXISTS (SELECT 1 FROM customer_order c WHERE c.id_proforma = p.id AND c.status IN (1, 3))', 'DO 0');
PREPARE st FROM @sql;
EXECUTE st;
DEALLOCATE PREPARE st;
