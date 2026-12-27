# CLAUDE.md — marketing/ (domaine Marketing · tables `mar_`)

Lire d'abord le `CLAUDE.md` de la racine (règles des quatre domaines, clés, migrations).

- **Périmètre** : campagnes (mesure, objectifs produits, annexes, agences, note de campagne), contrôle des posts
  (Brand Guard), publication sur les réseaux, newsletter clients, avis et réputation (Google), MétaDonnée (leads Meta),
  fidélité, promotions des jours creux, visibilité Google. La prospection B2B locale est passée dans le portail
  Commercial le 19/11/2026 (`commercial/`, page `/commercial/prospection/`, table `sm_prospect`).
- **À côté, dans `app/`** : l'application Marketing elle-même (campagnes du module, catalogues imprimés, Social),
  entrée dans ce dépôt le 09/12/2026 (elle avait le sien, `marketing` ; décision de Sam, qui remplace celle
  du 21/11/2026, `docs/PORTAILS.md`). Ses règles : `app/CLAUDE.md`. Être dans le même dépôt ne change pas la
  frontière : le cockpit (`src/`, `public/`, `bin/`) lui parle par son API d'intégration (`mar_api_url`), comme
  `panel/src/catalogues_magasin.php` ; il ne lit pas ses tables et ne charge aucun de ses fichiers, et elle ne charge
  rien de `shared/`. Elle est livrée à part (`.github/workflows/marketing-ci.yml`), pas avec le cockpit. Le signage
  (régie d'affichage) n'est ni ici ni dans `app/` : depuis le 09/12/2026 il a son dossier, `signage/`, à la racine.
- **Tables** : `mar_*` uniquement. Les tables du module Marketing autonome (`mar_campaign`, `mar_lever`, `mar_shop`…)
  appartiennent à l'application (`app/db/migrations/`, dont la 045) : n'en changer ni le nom ni la structure depuis
  le cockpit ; une migration du module se fait dans `app/db/migrations/`.
- **Code** : `src/` (registre historique `marketing_tables.php`), écrans `public/` (`marketing/`, `newsletter/`,
  `fidelite-app/`, `fidelite-test/`, `assistant/` — un simple renvoi vers l'assistant du Marketing), sondes et essais
  dans `tools/`. Retirées le 21/11/2026 : les sources de l'ancien assistant (`tools/assistant-src`) et la copie de
  l'API du module (`public/api/marketing/`, avec `sql/mar-referentiels.sql` et `POST /admin/marketing-restaure`) —
  elles vivent dans l'application (`app/`).
- **Crons** : `marketing/bin/metadonnee_cron.sh`, `marketing/bin/visibilite_cron.sh` (le lundi, 06:40), `marketing/bin/newsletter_cron.sh`, `marketing/bin/social_cron.sh` (posés par `shared/bin/deploy.sh`).
- **Clés** : Meta, SMSAPI, LinkedIn… par `shared/src/erp_cles.php` (portail `mar` ou `commun`), jamais en SQL direct
  (`php shared/bin/tests_cles_acces.php`). L'application a ses propres accesseurs (`app/CLAUDE.md`).
- **Fonds et types de campagne** (21/11/2026) : le cockpit n'écrit plus `mar_fund_*` ni `mar_campaign_type` ; ses
  écritures (`shared/src/writes.php`) passent par l'API du module (`marketingAppel`, jeton de service). Ne pas
  revenir à des écritures SQL directes : `marketing/bin/tests_fonds_relais.php` le vérifie. Le grand livre se LIT aussi
  au module (`src/fonds.php`, GET /fonds) : ne pas y remettre de requête sur `mar_fund_*`, `mar_shop`, `mar_lever`, `mar_campaign`.
  Les campagnes, les types et les statuts aussi (`src/campagnes.php` : GET /marketing, budget des campagnes), et la
  mesure des campagnes (`src/mesure.php`, par `campagnesDatees`, `campagneFiche`, `campagneBoutiques`), la note de
  campagne (`src/mkt_brief.php`, par `campagneFiche`), le hub (`src/marketing_hub.php`, par `campagnesModule` et
  `campagneShopIds`), les objectifs produits, les annexes et les KPI par levier (`leviersTous`), et les agences
  (`src/mkt_agences.php`, lues et écrites par `…/agencies`). Plus aucune requête sur les tables propres au module : ne
  pas en remettre ; ce qui manque se demande au module (une route), comme pour les agences.
- **Tests** : `php marketing/bin/tests_fonds_relais.php`, `tests_campagnes_lecture.php`, `tests_agences_relais.php`, `tests_metadonnee.php`, `tests_newsletter.php`, `tests_promos*.php`, `tests_bons.php`,
  `tests_canaux.php`, `tests_fidelite_cartes.php` (les cartes par public et le bingo, 28/11/2026), `tests_types_clients.php` (les types de clients lus par la cible des campagnes, 10/12/2026), `tests_catalogue.php`, `tests_verser_medias.php` (vidéos et photos étiquetées vers TF Buddy, plan `docs/medias/*.json`, 27/12/2026) ; `php marketing/tests/visibilite/run.php`.
