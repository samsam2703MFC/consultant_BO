# CLAUDE.md — shared/ (le partagé du cockpit · L'Atelier By)

Ce qui sert à plusieurs domaines (règle de la réorganisation du 19/11/2026) : lire aussi le `CLAUDE.md` de la racine.

## Ce dossier
- `src/` : la base (`Db.php`), où est le code (`depot.php`), l'accès (`acces.php`, `auth.php`), les clés (`erp_cles.php`,
  le SEUL accès à `erp_cles`), les clients de l'ERP et du panel (`erp_api.php`, `panel_api.php`, `panel_ventes.php`), de
  l'IA (`anthropic.php`), l'envoi (`smtp.php`, `sms.php`, `push.php`), le gabarit des documents (`doc.php`), les
  migrations (`migrations.php`, registre `reorg_tables.php`), et les monolithes qui servent tous les domaines :
  `endpoints.php` (lectures), `writes.php` (écritures), `installer.php` (création des tables, migrations en tête).
- `public/` : la SPA du cockpit (`index.html`, `assets/js/app.js`, `templates.js`), le routeur de l'API
  (`shared/public/api/index.php`, servi à `/consulant_bo/api/cockpit/…` et `/formation/api/cockpit/…`), le design system.
- `shared/sql/schema.sql`, `shared/sql/seed.sql`, `shared/sql/grants.sql` ; `shared/config/` (`config.php` hors Git) ; `db/migrations/`.
- `bin/` : `deploy.sh`, `migrer.php`, `assembler_public.php`, les tests transverses, la console des comptes.
- **La date d'un cache à part** (`src/cache_date.php`, 05/12/2026) : un cache gardé dans `ceo_app_setting` sous la
  forme {le, …} (`rcServi`, `mfGarder`, `vfGarder`) passe par `cacheGarder()` ; relu identique à la date près, il ne se
  réécrit pas, seule sa date part dans une petite ligne `le:<clé>` = {le, de}, qui ne vaut que pour la valeur datée
  `de`. Qui lit la fraîcheur d'un de ces caches passe par `cacheDate($cle, $c['le'])`. Mesuré le 28/11/2026 : ces caches
  (listes de prix, matières, analyse de la Vérification, Résultat) faisaient 90 % des écritures de MySQL.
  `php shared/bin/tests_cache_date.php`.
- **La garde d'accès** (`src/acces.php`) : une session de magasin est limitée à son magasin. Un magasin qui n'est ni un
  entier positif ni une chaîne de chiffres, ou passé sous une clé voisine (`id_shop`, `store`, `Shop`… :
  `ACCES_CLES_VOISINES`), rend 400 « Magasin illisible » avant tout gestionnaire (05/12/2026, audit complet, part 9 ;
  `php shared/bin/tests_acces_magasin.php`).
- **La connexion du magasin au dashboard** (18/12/2026, Sam : « téléphone, PIN et code SMS », « token 24 h », « moi du
  consultant je peux entrer dans tous » ; maquette `docs/maquettes/acces-dashboard-magasin`, « Valider et coder ») :
  `src/acces_magasin.php` (préfixe `amg`). La page `/connexion/`, volet Magasin : téléphone et PIN TF Buddy, puis le code
  SMS (`POST /acces/magasin/telephone|code|sms`, par TF Buddy `/panel/auth/*`) ; le magasin du jeton doit être du réseau.
  Une session `panel_acces_connexion` de 24 h, cookie signé `m2|shop|sid|exp`, SameSite=Strict (aucun autre site ne
  l'emporte) ; ni PIN ni code gardés. Les anciens codes des magasins (`/acces/magasin`, `/acces/codes`) répondent 410 ; le
  compte franchisé de la console n'ouvre plus de magasin. Le réglage `magasinsConnexion` (« exigee », Pilotage ›
  Franchisés › Accès & usage) ne vaut que si la connexion du siège est fermée (`accesMagasinsExige`) ; les routes des
  appareils (`ACCES_MAGASIN_APPAREILS` : tablette, caisse, planogramme, production, pwa…) restent ouvertes. Le siège
  entre dans tous les magasins (barre « Vue consultant » du dashboard). Les minutes : `POST /dashboard/presence`, table
  `panel_usage_minute`, une minute par magasin, jamais le siège. Tests : `php shared/bin/tests_acces_magasin_tel.php`.
  **Les autres applications des magasins** (18/12/2026, Sam : « fais-le » ; maquette `docs/maquettes/acces-applications-magasin`) :
  quand c'est exigé, le catalogue de formation (`data-magasin="1"` de la garde) demande la même connexion, sauf pour la
  tablette du poste, qui y lit avec le jeton de son appareil (`ACCES_CATALOGUE_TABLETTE`, GET, `tablette` de `/acces/moi`,
  `data-tablette="1"`) ; le suivi des visites (`/suivi/`) et l'audit des fournisseurs (`/audit/`) gardent leur lien, mais
  il faut AUSSI la session du magasin du lien ou du siège (`accesRefusLien`, avant `suRoutePublique` / `auRoutePublique` ;
  garde `data-magasin="lien"`, qui ne change pas le `?shop` ; 403 pour le lien d'un autre magasin). Restent ouverts : les
  appareils, dont la tablette d'autocontrôle (`/autocontrole/magasin`) et leur lecture de la liste des magasins (`GET
  /stores`, `ACCES_APPAREILS_LECTURE`) ; les liens personnels (app employé, page du Master, suivi d'ouverture). La liste
  montrée au Pilotage : `ACCES_APPLICATIONS`. La page de connexion reste sur le volet Magasin pour ces pages
  (`versDashboard` de `connexion.js`). `formation/public/formation/garde.js` est la COPIE IDENTIQUE de
  `shared/public/assets/js/garde.js` (`php shared/bin/tests_portails.php`).

## Stack
- **Backend** : PHP ≥ 8.1, sans framework et sans Composer à la racine. PDO MySQL via `shared/src/Db.php`.
- **Frontend** : HTML, CSS et JavaScript vanilla, sans compilation (sauf `panel/public/tablette`, compilé ailleurs ;
  `marketing/public/assistant` n'est plus qu'un renvoi vers le Marketing).
- **Base** : celle du panel (`atelierby_db`), partagée avec d'autres applications (panel TF Buddy, PWA consultant,
  CRM) : ne jamais toucher à leurs tables. Les tables se créent au premier appel (`CREATE TABLE IF NOT EXISTS`) ; les
  renommages passent par `shared/db/migrations/`, lancées en tête de `ensureInstalled()` et par `deploy.sh`.
- **Secrets** : les clés d'intégration dans `erp_cles` (`shared/src/erp_cles.php`) ; l'accès à la base dans
  l'environnement ou `shared/config/config.php` (hors Git, réécrit par `shared/bin/deploy.sh`). Le dossier privé est
  `/var/lib/consulant_bo/prive` (hors web, hors livraison).
- **Déploiement** : `.github/workflows/deploy.yml`, déclenché par un push de `shared/deploy.trigger` sur la branche de
  déploiement. Il lance `shared/bin/deploy.sh` en root sur le serveur : rsync de la racine du dépôt, `config.php`,
  migrations, site assemblé (`TARGET_DIR/public`), alias Apache, crons dans `/etc/cron.d`.

## Mise en ligne : toujours depuis la branche par défaut (19/11/2026)
La branche par défaut (`claude/new-session-deedox`) fait référence ; la branche de déploiement
(`claude/deploiement-application-serveur-lmz1bm`) la suit et pointe sur le même commit. Pour mettre en ligne :
1. le travail, avec sa ligne ajoutée à `shared/deploy.trigger`, entre dans la branche par défaut par une PR fusionnée ;
2. la branche de déploiement avance en avance rapide jusqu'au commit de fusion :
   `git push origin <sha>:refs/heads/claude/deploiement-application-serveur-lmz1bm`. Le changement de
   `shared/deploy.trigger` lance la livraison ; un saut qui ne touche pas `shared/deploy.trigger` ne livre rien.

Jamais de commit, de fusion, de cherry-pick ni de push forcé directement sur la branche de déploiement. Si elle a des
commits absents de la branche par défaut (l'avance rapide est refusée), les ramener d'abord dans la branche par
défaut par une PR, puis avancer.

## Règles
- **La connexion commune des consultants** (12/12/2026) : `src/connexion.php` (routes `/acces/telephone|code|lien|aller|ticket|comptes|reglages` ; `POST /acces/ticket` : l'échange du ticket par
  l'application Marketing, au jeton de service seul)
  et `src/erp_connexion.php` (copie IDENTIQUE dans le CRM) ; tables `erp_comptes`… ; page `/connexion/`, matrice
  `/connexion/comptes/`. Voir `docs/PORTAILS.md` (« La connexion commune »). Depuis le 18/12/2026 le cookie `erp_s` vaut
  pour le domaine parent (atelierby.be, www, crm ; propre à l'hôte sur une IP) et l'« aller » du ticket est absolu : on
  passe d'un portail à l'autre sans se reconnecter (« Sans se reconnecter d'un portail à l'autre », même document).
- Aucune URL, clé, scope ou identifiant écrit en dur dans le code : `erp_cles`, environnement ou `config.php`.
- Ne jamais journaliser une clé privée, un jeton, une assertion JWT ou un NISS en clair.
- **Le jeton de Trooper** (04/12/2026) : Trooper (dépôt WSB, `trooper/`) appelle l'API du cockpit en HTTPS avec l'en-tête
  `X-Trooper-Jeton`, égal à la clé commune `trooper_jeton_service` d'`erp_cles` (32 caractères au moins), à côté du jeton
  des portails (`X-Service-Token`, `erp_jeton_service`). Ce n'est jamais une identité (ni siège, ni magasin) : il ouvre
  les lectures (GET hors `TROOPER_INTERDITS`), `POST /rapports/apercu` sans `envoyer` ni `destinataires`, les écritures
  de `/formation/…` hors `/formation/sop/tablette/…` (imports `sop/importer`, `ref/importer-crm`, `ref/importer-panel` et
  envoi de la médiathèque compris, exprès : `TROOPER_INTERDITS` ne filtre que les lectures), et `GET /trooper/routes`
  (ses lectures, à lui seul, un objet JSON même vide) ; jamais `/formation/tablettes…` (PIN, appareils), ni en lecture ni
  en écriture ; rien d'autre (`shared/src/trooper_service.php`). Dès que l'en-tête est là, le jeton SEUL décide
  (`accesRefus`) : ni cookie ni session ; faux ou vide, 401 ; route fermée à Trooper, 403. Les gestionnaires qui
  vérifient eux-mêmes le siège (examens, médiathèque, formation continue) l'acceptent sur ses routes, et ses écritures y
  sont signées « Trooper ».
  **Le jeton Bureaux** (12/12/2026) : un second jeton, `trooper_jeton_bureaux` (même en-tête, tiré par
  `php shared/bin/trooper_jeton.php --bureaux`, affiché une fois, jamais journalisé, refusé s'il égale `trooper_jeton_service`).
  Il n'ouvre que `GET /stores`, `GET /trooper/bureaux`, `GET /trooper/bureaux/meta|questionnaire/{id}` et
  `PUT /trooper/bureaux/meta/{id}` (`trooperBureauxPermise`) ; le jeton de Trooper lit `GET /trooper/bureaux*`, jamais le `PUT`.
  **Jamais un lien « capacité » par son jeton** (R31) — un lien qui authentifie une personne ou permet d'écrire, sans
  autre identité : la route dont c'est l'objet est fermée (`TROOPER_LIENS` : `GET /suivi/lien`, `POST /dashboard/social/ouvrir`, un POST depuis le 05/12/2026) ;
  le champ d'une route de données est retiré de ce qu'il lit (`TROOPER_CHAMPS_RETIRES`, `trooperExpurger`, appliqué par le
  routeur après le cache) : `/masters` › `masters[].jeton`, `/consultants/gestion` › `ics` et `webcal`, `/visites/reglages`
  et `/rapports` › `cronUrl`, `/marketing/newsletter` › `reglages.cron` ; un `jeton=` resté dans un texte (aperçu d'un
  courriel au franchisé) y est masqué. Les liens de lecture de médias (photos signées à durée courte, `/pwa/tasks/photos`)
  restent. Une route nouvelle qui rend un tel lien s'ajoute à l'une des deux listes, avec son test.
  Le tirer : `php shared/bin/trooper_jeton.php` sur le serveur (affiché une fois, jamais journalisé) ; un jeton déjà rangé
  ne se remplace qu'avec `--remplacer` (cela coupe Trooper du cockpit, du Marketing et du Social jusqu'à ce que le nouveau
  soit dans sa configuration). Test : `php shared/bin/tests_trooper_service.php`.
  **Les routes Bureaux** (12/12/2026, `src/trooper_bureaux.php`, préfixe `tbx`) : `GET /trooper/bureaux?jours=N` (1 à 90,
  60 par défaut) rend `{lu, jours, leads, demandes}`, deux listes JSON même vides, toutes boutiques : les leads Meta
  (`mar_md_lead`) et les demandes du questionnaire (`panel_bureau_dev`, dont MySQL n'extrait que société, bureau et code
  postal : jamais `donnees` entier ni son logo), **sans** nom de contact, e-mail, téléphone, adresse ni lien « capacité » ;
  `retard` y est l'échéance (« AAAA-MM-JJ HH:MM:SS ») où le lead est en retard. Le détail (`…/meta/{id}`,
  `…/questionnaire/{id}`, 404 `introuvable`) porte les coordonnées. **Rien ne se crée** : ni questionnaire (jamais
  `GET /dashboard/bureaux-dev`, qui en ouvre un), ni lead, ni demande, ni appel à TF Buddy (seul `mdTables()` range, une
  fois sur une base neuve, le jeton d'horloge `mdJeton`). `PUT /trooper/bureaux/meta/{id}` relie un lead **seulement s'il
  est `a_attribuer`** : corps exactement `{"shopId"}` (sinon 422 `corps`), magasin de `/stores` (sinon 422 `magasin
  inconnu`), puis le lead est pris d'un seul coup (`UPDATE … WHERE etat = 'a_attribuer'`), `wr_md_lead_put` fait le reste
  (journal) et le lead **part toujours à l'ERP du magasin**, comme par le bouton « Attribuer » du cockpit (`envoyer: true`) :
  par `wr_md_lead_put` si `erp.envoiActif` est allumé, sinon par `mdEnvoyer($id, true)`, une seule fois ; `envoyer` reste
  refusé dans le corps, le serveur décide. 200 `{ok, envoi}`, même si une exception suit la prise (le lien est fait ;
  `envoi.ok` faux, l'exception au journal). Plus à attribuer (même pris entre-temps), 409 `{error: deja_relie, magasin}`
  sans rien changer. Test : `php shared/bin/tests_trooper_bureaux.php`.
- On écrit en français : code commenté, messages de commit, interface. Les commits sont atomiques.
- Une page autonome appelle son API à côté d'elle, en chemin relatif, et l'alias Apache la sert à la racine.
- Un module qui ne sert qu'un domaine va dans ce domaine, pas ici.
