-- Copie de la base ERP (serveur de test, poste local) : coupe la connexion à l'application franchise, pour qu'une copie
-- n'écrive jamais dans le vrai catalogue d'un réseau. Lu par deploy/server.sh (après l'import) et dev/start.sh.
-- Une base d'avant la migration 287 n'a pas ces tables : chaque ligne vérifie d'abord la sienne.
SET @q = IF((SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'n_franchise_connection') = 0, 'DO 0', 'UPDATE n_franchise_connection SET is_active = 0');
PREPARE cut FROM @q; EXECUTE cut; DEALLOCATE PREPARE cut;
SET @q = IF((SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'n_app_secret') = 0, 'DO 0', 'DELETE FROM n_app_secret WHERE code LIKE ''franchise\\_app\\_%''');
PREPARE cut FROM @q; EXECUTE cut; DEALLOCATE PREPARE cut;
SET @q = IF((SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'erp_cles') = 0, 'DO 0', 'DELETE FROM erp_cles WHERE cle LIKE ''franchise\\_app\\_%''');
PREPARE cut FROM @q; EXECUTE cut; DEALLOCATE PREPARE cut;
SET @q = IF((SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'n_prod_param') = 0, 'DO 0', 'UPDATE n_prod_param SET value = ''0'' WHERE code = ''franchise.auto_push''');
PREPARE cut FROM @q; EXECUTE cut; DEALLOCATE PREPARE cut;
