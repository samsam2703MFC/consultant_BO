# L'Atelier By — Base de données du Recrutement

*Mis à jour le 7 novembre 2026 (audit, lot 3). L'ancienne version de ce document (juillet 2026 : préfixes `fl_*`,
`cd_*`, 18 tables `crm_*`) ne décrivait plus la base ; le détail vit désormais dans les fichiers ci-dessous.*

## Où lire la structure

- **`app/db/schema-reference.sql`** : la structure RÉELLE de la production (toutes les tables `crm_*` et
  `erp_cles`), relevée par `tools/schema-reference.php` (workflow GitHub « Schéma de référence », lecture
  seule). `CREATE TABLE IF NOT EXISTS`, aucun `DROP`, aucune donnée : le rejouer ne crée que les tables
  absentes. Généré : on le régénère après un changement de schéma, on ne l'édite pas.
- **Le code reste maître du schéma** : chaque module crée et fait évoluer ses tables au moment où il en a
  besoin, sous un drapeau de version dans `crm_settings` (`*_schema_v`, reprises `*_2026_10`, `*_2026_11`).
  Le déploiement GitHub ne touche jamais la base directement.
- **`CLAUDE.md`** (à la racine) : à quoi sert chaque table, module par module.

## Règles

- Une seule base MySQL 8 (`atelierby_db`), partagée avec les autres portails de l'ERP. Les tables de ce
  dépôt (CRM, questionnaire public, page franchise, `pwa_rec_own`) commencent toutes par **`crm_`** ; les
  clés d'intégration communes à tout l'ERP sont dans **`erp_cles`**.
- **Collation** : celle de la base (`utf8mb4_0900_ai_ci`). Une nouvelle table ne précise PAS de collation
  (`DEFAULT CHARSET=utf8mb4` seul). Contrôle et remise en ordre : workflow « Collations de la base »
  (`tools/collations.php`).
- **Adresses e-mail** : comparées par `email = ?` (la collation est insensible à la casse) ; le paramètre est
  mis en minuscules et rogné par l'appelant.
- **Base neuve** : `schema-reference.sql`, puis `php tools/premier-compte.php <e-mail> "<Nom>"` (premier
  administrateur, mot de passe tiré au hasard, seulement si `crm_users` est vide).
- **Diagnostic** (lecture seule, aucune donnée de personne) : workflow « Diagnostic des données »
  (`tools/diag-*.php`), dont `diag-schema.php` (moteur, collations, index).
