# Dépôt des quatre domaines — L'Atelier By

Décision du 19/11/2026 (elle remplace celle du 06/11 : `rec_` / `mar_` / `pil_` / `frm_`) : quatre domaines, un dossier
et un préfixe de tables chacun. Chaque dossier a son `CLAUDE.md` : lis celui du dossier où tu travailles.
Le portail Commercial (`commercial/`, `sm_`, servi à `/commercial/`) s'y est ajouté le même jour, sur les mêmes règles.

| Domaine | Dossier | Tables |
|---|---|---|
| Marketing | `marketing/` | `mar_` |
| Formation | `formation/` | `for_` |
| Pilotage (consultant) | `consultant/` | `con_` |
| Dashboard / day panel franchisé | `panel/` | `panel_` |
| Commercial (portail du commercial B2B, ajouté le 19/11/2026) | `commercial/` | `sm_` |
| Trooper, l'assistant vocal du PDG (ajouté le 28/11/2026) | `trooper/` | `ai_tro_` (`troop_` jusqu'au 29/11/2026, migration 007) |
| Signage, la régie d'affichage des écrans des magasins (ajouté le 09/12/2026) | `signage/` | `mar_sig_` (base SQLite de la régie, pas la base de l'ERP) |
| Recrutement, le CRM (ajouté le 12/12/2026) | `recrutement/` | `crm_` |
| Investisseurs : page d'appel, espace investisseur, espace candidat (ajouté le 02/01/2027) | `invest/` | `inv_` |
| Partagé | `shared/` | noms conservés (`ceo_shop`, `ceo_app_setting`, `ceo_journal_entry`, `erp_cles`…) |
| Hors périmètre | `pilotage-reseau/` | copie de l'ERP (`pilotage-reseau/apps/production`, base `erp`), module RH (`hr_dimona_*`) |

- **L'application Marketing** (campagnes, catalogues imprimés, Social) vit dans `marketing/app/` depuis le
  09/12/2026 (décision de Sam, qui remplace celle du 21/11/2026 : elle avait son dépôt, samsam2703MFC/marketing, versé
  ici avec son historique). C'est une application construite (Vite, React) avec sa propre API PHP, livrée à part vers
  `/var/www/html/marketing` : `marketing/src` et `marketing/public` restent le marketing du cockpit, qui lui parle par
  son API (`mar_api_url`), jamais par ses tables ni par ses fichiers. Lire `marketing/app/CLAUDE.md` avant d'y
  travailler. Détail : `docs/PORTAILS.md`.
- **Le signage** (régie d'affichage, « Marketing en magasin ») est sorti du dépôt `marketing` le 09/12/2026 : il vit
  dans `signage/` (Node.js ≥ 22.5, base SQLite, tables `mar_sig_` inchangées), avec son historique. Ce n'est pas du
  PHP et il n'entre pas dans le site assemblé : service `signage` du serveur, `/var/www/signage`, adresses `/signage`
  et `/film`. Lire `signage/CLAUDE.md`.
- **Le Recrutement** (le CRM, « Recrutement & Développement ») avait son dépôt, samsam2703MFC/atelier-espace-candidat ;
  il vit dans `recrutement/` depuis le 12/12/2026 (demande de Sam), avec son historique. Comme l'application Marketing,
  c'est une application à part (Vite, React, son API PHP : `app/crm`, `app/api`, `app/franchise`, `app/pwa_rec_own`) :
  elle ne charge pas `shared/`, n'entre pas dans le site assemblé et le cockpit ne l'emporte pas. Sa livraison :
  `.github/workflows/recrutement-deploy.yml`, depuis la branche de déploiement dès que `recrutement/**` y change (cibles
  inchangées : `/var/www/crm`, `/var/www/espace-candidat`, `/var/www/franchise-landing`, `/var/www/pwa_rec_own`) ; ses
  autres workflows sont les `recrutement-*.yml`. Lire `recrutement/CLAUDE.md` avant d'y travailler.
  `recrutement/app/crm/api/lib/erp_connexion.php` reste la COPIE IDENTIQUE de `shared/src/erp_connexion.php`
  (`php shared/bin/tests_connexion.php`, `recrutement/tools/check-traduction.sh`). Ses clés : `erp_cles` par son accesseur
  `lib/cles.php` seul (copie identique par API ; ses outils de diagnostic aussi), vérifié par `tests_cles_acces.php`.
- **Tables** : une table, un domaine, `{préfixe}_{entité}` en snake_case. Ce qui sert à plusieurs domaines va dans
  `shared/` (code) et garde son nom (tables). Renommer une table : une migration `shared/db/migrations/NNN_*.php`
  (`up` / `down`, un `RENAME TABLE`, jamais de `DROP`), le registre `shared/src/reorg_tables.php`, et
  `php shared/bin/migrer.php statut | up | down <nom>`.
- **Clés** : toutes dans `erp_cles` (la table des clés commune, la « erp_keys » de la réorganisation), lues et écrites
  par `shared/src/erp_cles.php` et par lui seul — aucune requête SQL directe sur `erp_cles`. Les valeurs y sont en
  clair. Dans l'environnement : l'accès à la base, rien d'autre de nouveau. L'application Marketing (`marketing/app/`)
  ne charge pas `shared/` : elle a ses deux accesseurs, un par API (`api/src/Support/Keys.php`,
  `api/social/src/cles.php`), et chiffre ses propres lignes (`mar.{module}.{nom}`) ; la même règle y vaut, vérifiée
  pour tout le dépôt par `php shared/bin/tests_cles_acces.php`.
- **Code** : un module serveur dans `<domaine>/src/`, ses pages dans `<domaine>/public/`. Le site servi est assemblé
  (`shared/bin/assembler_public.php`) : les adresses publiques ne dépendent pas du dossier ; `public/uploads/` (fichiers
  déposés) ne bouge jamais. `shared/src/depot.php` dit où est la racine et où est le code.
- **Déploiement** : un seul pour le cockpit et ses domaines, `.github/workflows/deploy.yml` + `shared/bin/deploy.sh`,
  déclenché par `shared/deploy.trigger` sur la branche de déploiement. L'application Marketing a le sien, sur la même
  règle et la même branche : `.github/workflows/marketing-ci.yml` (déclencheur `marketing/app/deploy.trigger`) ; le
  cockpit n'emporte pas `marketing/app/`.
  Mise en ligne **toujours depuis la branche par défaut** : PR fusionnée dans `claude/new-session-deedox` (avec sa
  ligne dans `shared/deploy.trigger`), puis avance rapide de `claude/deploiement-application-serveur-lmz1bm` jusqu'à
  ce commit ; jamais de commit ni de fusion directe sur la branche de déploiement (détail : `shared/CLAUDE.md`).
  La régie a aussi sa livraison, `.github/workflows/deploy-signage.yml`, qui part de la
  même branche de déploiement dès que `signage/**` y change (pas de ligne dans `shared/deploy.trigger`).
- **Tests** : `php shared/bin/tests_noms_globaux.php` et `php shared/bin/test_chargement.php` (bloquants en CI), puis
  `*/bin/tests_*.php` et `php pilotage-reseau/tests/hr/run.php`. Ceux de l'application Marketing (MySQL 8, build du
  front, recette du Social) sont dans `marketing/app/CLAUDE.md` et tournent sur chaque pull request qui la touche.
  La régie : `cd signage && npm ci && npm test`.
- **Écarts connus, non corrigés** (REORG_PLAN.md §8) : lectures SQL directes des tables de l'ERP et d'autres
  applications, URL écrites en dur, routes hors format `/api/v1/{app}/{domaine}/{ressource}`.
- Registre et règles des portails : `docs/PORTAILS.md`. Design system : `docs/DESIGN_SYSTEM.md`. Standard d'API :
  `docs/API_STANDARD.md`. La réorganisation : `REORG_PLAN.md`, `REORG_REPORT.md`.
