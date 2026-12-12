# Ce que le tableau de bord reprend de l'agent Commercial de Trooper : plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** « Vos demandes de bureaux » en tête de Livraison › Bureaux, et le plafond de remise des offres avec l'accord du siège (tableau de bord et portail Commercial).

**Architecture:** Deux modules serveur neufs dans `panel/src/` (lecture des demandes ; plafond et accords), branchés dans le routeur `shared/public/api/index.php` et dans les chemins existants des offres (création, envoi par Troop, PDF). Trois écrans touchés : `clients.js` (mode bureaux), `offres.js`, `commercial.js`. Les règles pures sont des fonctions sans base, testées sans base.

**Tech Stack:** PHP 8 (routes `ep_*` / `wr_*`, `Db`, `setting` / `settingEcrire`), JS sans framework du tableau de bord, tests PHP en doublures (`*/bin/tests_*.php`), captures Playwright.

**Spec:** `docs/superpowers/specs/2026-12-12-commercial-repris-trooper-design.md` (maquette : `panel/docs/maquettes/commercial-repris-de-trooper/`)

## Global Constraints

- Français partout (commentaires, textes, commits). Aucun tiret cadratin (U+2014) dans un texte affiché, un dictionnaire ou un littéral hors commentaire. U+00A0 avant « : », « ? », « ; », « % » et dans « 26 h ».
- Design system v2 (`shared/public/assets/ds/global.css`) : ses variables et les classes des écrans voisins ; un seul bouton bordeaux principal par écran ; l'état par la couleur du texte, sans badge ; pas de pilule.
- Clés et jetons par `shared/src/erp_cles.php` seulement ; jamais un jeton dans un journal ni une réponse.
- Une session de magasin n'ouvre que `ACCES_FRANCHISE` et son magasin : toute nouvelle route franchisé est sous `/dashboard/…` et vérifie le `shop` ; les routes du siège sont sous `/commercial/…`.
- Rien de plus n'est écrit dans TF Buddy ; rien ne change aux leads (MétaDonnée).
- Noms globaux uniques : `php shared/bin/tests_noms_globaux.php` doit passer ; `php shared/bin/test_chargement.php` aussi.
- Préfixes : `bxd` (demandes de bureaux), `opl` (plafond et accords). Table : `panel_offre_accord`. Réglage : `offres_plafond_remise` (15 par défaut).
- Les dates de la base sont l'heure du serveur, « AAAA-MM-JJ HH:MM:SS ».
- Après une route du tableau de bord : `python3 panel/tools/dashboard-api-index.py` (régénère `panel/public/dashboard/api-index.json`).
- Commits en français, terminés par :
  ```
  Co-Authored-By: Claude Opus 5.5 <noreply@anthropic.com>
  Claude-Session: https://claude.ai/code/session_01BN39E3KLac1Q3E3AZwNNTG
  ```

## Review Focus

1. Un franchisé qui demande `?shop=` d'un autre magasin, ou le détail d'un lead d'un autre magasin : 403 / 404, jamais les coordonnées.
2. Une remise en « € / pièce » (type 2) ou une ligne à quantité ou prix nul : le pourcentage se calcule sans division par zéro, et la ligne nulle ne bloque pas.
3. Un accord accordé à 20 %, puis le franchisé monte la remise à 30 % : l'offre attend de nouveau (et une nouvelle demande part à la modification).
4. MétaDonnée ou TF Buddy injoignable : le bloc des demandes dit qu'il ne se lit pas, la page Bureaux reste utilisable ; les offres restent lisibles.
5. Une offre convertie ou archivée n'est jamais « en attente d'accord » et ne paraît pas dans les accords à traiter.

---

### Task 1 : les demandes de bureaux, côté serveur

**Files:**
- Create: `panel/src/bureaux_demandes.php`
- Modify: `shared/public/api/index.php` (à côté de `bdvRoute`), le chargement des modules du panel (là où `bureaux_dev.php` est chargé)
- Test: `panel/bin/tests_bureaux_demandes.php`

**Interfaces:**
- Consumes: `tbxLead(array $row, array $reg, int $t, array $mags): array`, `tbxDemande(array $row): array`, `tbxChampSql`, `tbxRetard` (`shared/src/trooper_bureaux.php`) ; `mdTables`, `mdReglages`, `mdMagasins` (`marketing/src/metadonnee.php`) ; `ensureBureauxDevTables`, `bdvShop` (`panel/src/bureaux_dev.php`).
- Produces:
  - `bxdEtape(array $d): int` : 0 à 4, pour une ligne `tbxLead` (source meta) ou `tbxDemande` (source questionnaire).
  - `bxdGroupe(array $d, int $now): string` : `a_traiter` | `en_cours` | `en_ligne` | `''`.
  - `bxdSous(array $d, int $now): array{texte: string, retard: bool}` : la sous-ligne d'état.
  - `bxdPhrase(array $aTraiter, int $now): string` : la phrase de Troop, '' si rien n'attend.
  - `GET /dashboard/bureaux-demandes?shop=` → `{shop, lu, comptes: {a_traiter, retard, en_cours, en_ligne}, phrase, groupes: {a_traiter: [], en_cours: [], en_ligne: []}}`, chaque ligne : la ligne légère + `etape`, `sous`, `retard` (bool), `lien` (ERP, leads seulement).
  - `GET /dashboard/bureaux-demandes/meta/{id}?shop=` → `{lead: {…coordonnées, réponses…, lien}}` ; 404 si le lead n'est pas de ce magasin.

- [ ] **Step 1 : écrire les tests qui échouent** (`panel/bin/tests_bureaux_demandes.php`, doublures comme `shared/bin/tests_trooper_bureaux.php`) :
  - étapes meta : statut `perdu` → 0 ; `connecte` non nul → 4 ; statut ERP `bureau_cree` → 3 ; `contacte` non nul ou statut `contacte` → 2 ; sinon 1. Questionnaire : `rejoint` → 4, `cree` → 3, `refuse` → 0, sinon 1.
  - groupes : lead `etat` `a_attribuer` → '' ; lead `envoye` du magasin, étape 1 → `a_traiter` ; étape 2 ou 3 → `en_cours` ; étape 4 connecté il y a 10 jours → `en_ligne`, il y a 40 jours → '' ; questionnaire `a_valider` ou `reprise` → `a_traiter`, `hors_zone` → '' ; `cree` → `en_cours`.
  - sous-ligne : lead à l'échéance passée de 26 h → `{texte: "pas vue depuis 26 h", retard: true}` (U+00A0 dans « 26 h ») ; lead vu à 10:05 → « vue à 10 h 05 » ; en ligne → « depuis le 28/11 ».
  - phrase : vide → '' ; une demande reçue il y a 26 h → « Lumen Consulting attend depuis 26 h : un appel aujourd’hui. » ; deux → « 2 demandes attendent : A depuis 26 h, B depuis 40 min. ».
  - route : la lecture SQL filtre `shop_id = ?` sur `mar_md_lead` et `panel_bureau_dev`, sur 60 jours ; aucune colonne de coordonnées dans la liste ; le détail d'un lead d'un autre magasin → 404 ; `shop` manquant → 400.
- [ ] **Step 2 :** `php panel/bin/tests_bureaux_demandes.php` → échoue (fonctions absentes).
- [ ] **Step 3 :** écrire `panel/src/bureaux_demandes.php` et le brancher (routeur, chargement).
- [ ] **Step 4 :** le test passe ; `php shared/bin/tests_trooper_bureaux.php`, `php panel/bin/tests_bureaux_dev.php`, `php shared/bin/tests_noms_globaux.php`, `php shared/bin/test_chargement.php` passent ; régénérer l'index de l'API.
- [ ] **Step 5 :** commit « Bureaux : les demandes du magasin réunies pour le tableau de bord (serveur) ».

### Task 2 : « Vos demandes de bureaux », l'écran

**Files:**
- Modify: `panel/public/dashboard/clients.js` (mode « bureaux » : le bloc au-dessus de « Bureaux en développement »), `panel/public/dashboard/clients.css`
- Create: `panel/docs/maquettes/commercial-repris-de-trooper/capturer-code.cjs` (les captures du code, comme `assistant-offres/capturer-code.cjs`)

**Interfaces:**
- Consumes: `GET /dashboard/bureaux-demandes?shop=` et `/meta/{id}` (Task 1) ; le tiroir d'une demande du questionnaire qui existe dans `clients.js`.
- Produces: le bloc `section.pcl-dem` (classe racine) ; ses lignes portent `data-bxd="meta:{id}"` ou `data-bxd="questionnaire:{id}"`.

- [ ] **Step 1 : le test d'abord** : `capturer-code.cjs` charge la vraie page (site assemblé, GET de production, la réponse de `/dashboard/bureaux-demandes` remplacée par un jeu fictif : 2 à traiter dont 1 en retard, 3 en cours, 1 en ligne), et vérifie : le bloc est au-dessus de `section.pcl-dev` ; trois chiffres 2, 3, 1 ; « dont 1 pas vue depuis 26 h » ; la phrase ; trois groupes dans l'ordre ; 4 traits par ligne dont le bon nombre pleins ; « Ouvrir » d'un lead ouvre un tiroir avec le téléphone et « Ouvrir dans l'ERP » ; « Ouvrir » d'une demande ouvre le tiroir existant ; réponse en erreur → une ligne « Les demandes ne se lisent pas : … » et le reste de la page s'affiche ; aucune erreur de page. Lancer : échoue (bloc absent).
- [ ] **Step 2 :** écrire le bloc, son tiroir et le style (repris de la maquette `capturer.cjs`, classes `pcl-…`).
- [ ] **Step 3 :** le script passe ; captures `code-bureaux.png` (1440 de large, deviceScaleFactor 2) et `code-bureaux-tiroir.png` ; `tests_panel_pages.php` passe.
- [ ] **Step 4 :** commit « Bureaux : « Vos demandes de bureaux » en tête de Livraison › Bureaux ».

### Task 3 : le plafond et les accords, côté serveur

**Files:**
- Create: `panel/src/offres_plafond.php`
- Modify: `panel/src/offres_client.php` (après une création ou une modification réussie : `oplDemanderSiBesoin` ; le PDF : 409 si l'offre attend), `panel/src/offres_agent.php` (`oaPlanifier` : pas d'envoi préparé pour une offre qui attend ; l'action `envoyer` : 409), `commercial/src/commercial.php` (`smRoute` : les routes du siège ; `ep_sm_alertes` : le nombre d'accords en attente), `shared/public/api/index.php`
- Test: `panel/bin/tests_offres_plafond.php`

**Interfaces:**
- Consumes: `ocNormaliser` (lignes : `qte`, `pu`, `remiseMontant`), `ocMienne(int $shop, int $id): array`, `setting`, `settingEcrire`.
- Produces:
  - `oplPlafond(): float` (réglage `offres_plafond_remise`, 15 par défaut, borné 0 à 100).
  - `oplRemisePct(array $ligne): ?float` : `remiseMontant / (qte × pu) × 100`, null si `qte × pu <= 0`.
  - `oplMaxRemise(array $offre): float` : la plus forte, 0 sans ligne.
  - `oplEtat(array $offre, float $plafond, ?array $accord): array{bloquee: bool, etat: string, pct: float, accord: ?array}` ; `etat` : `dans_plafond` | `a_demander` | `attente` | `accorde` | `refuse`. Une offre qui n'est pas « en cours » : `dans_plafond`, jamais bloquée.
  - `oplDernierAccord(int $shop, int $offre): ?array` ; `oplDemanderSiBesoin(int $shop, array $offre): ?array` (rien si dans le plafond, déjà couverte, ou une demande en attente existe).
  - Table `panel_offre_accord` (id, shop_id, offre_id, offre_nom, client_nom, total, pct, etat `attente|accorde|refuse`, motif, demande_le, decide_le, decide_par).
  - Franchisé : `GET /dashboard/offres-accord?shop=` → `{plafond, accords: {offreId: {etat, pct, motif, demande, decide}}}` ; `POST /dashboard/offres-accord {shop, id}` → demande à la main (422 si dans le plafond, 409 si une demande attend déjà).
  - Siège : `GET /commercial/accords` (en attente d'abord, puis 30 jours) ; `POST /commercial/accords/{id} {decision: accorde|refuse, motif}` (motif exigé pour un refus ; 409 si déjà décidée) ; `GET|PUT /commercial/accords/plafond {plafond}`.
  - `ep_sm_alertes` rend en plus `accords` (le nombre en attente).

- [ ] **Step 1 : tests qui échouent** (doublures, sans base ni réseau) :
  - `oplRemisePct` : 10 × 38 avec 38 € de remise → 10.0 ; remise type € / pièce rendue en montant → même calcul ; `qte` 0 → null.
  - `oplEtat` : 25 % avec plafond 15 sans accord → `a_demander`, bloquée ; avec demande en attente → `attente`, bloquée ; accordé à 25 → `accorde`, non bloquée ; accordé à 20 puis remise 30 → bloquée ; refusé → `refuse`, bloquée ; 15 % pile → `dans_plafond` ; offre convertie → non bloquée.
  - création d'une offre à 25 % → une ligne `panel_offre_accord` en attente ; une seconde modification à 25 % → aucune nouvelle ligne ; modification à 10 % → aucune.
  - PDF d'une offre qui attend → 409 et le texte « L’offre attend l’accord du siège (remise de 25 %, plafond 15 %). » ; `oaPlanifier` ne prépare aucun envoi pour elle ; l'action `envoyer` sur elle → 409.
  - siège : refuser sans motif → 422 ; accorder → `decide_par` = l'utilisateur de la session ; décider deux fois → 409 ; plafond 120 → 422 ; `ep_sm_alertes` compte les attentes.
  - franchisé : `POST /dashboard/offres-accord` d'une offre d'un autre magasin → 404 (via `ocMienne`).
- [ ] **Step 2 :** lancer → échoue.
- [ ] **Step 3 :** écrire `offres_plafond.php` et les branchements.
- [ ] **Step 4 :** le test passe ; `php panel/bin/tests_offres_agent.php`, `php commercial/bin/tests_commercial.php`, noms globaux, chargement passent ; index de l'API régénéré.
- [ ] **Step 5 :** commit « Offres : le plafond de remise du réseau et l'accord du siège (serveur) ».

### Task 4 : « Avant d'envoyer » dans Vendre › Offres

**Files:**
- Modify: `panel/public/dashboard/offres.js`, `panel/public/dashboard/offres.css`
- Modify: `panel/docs/maquettes/commercial-repris-de-trooper/capturer-code.cjs` (les captures des offres)

**Interfaces:**
- Consumes: `GET|POST /dashboard/offres-accord` (Task 3) ; dans `offres.js` : `totalLigne`, `margeLigne`, `zoneMarge`, `st.seuils.food`, `kpis()`.
- Produces: le bloc `.of-avant` (formulaire et fiche) ; la mention `.of-plaf` sous une remise au-dessus du plafond.

- [ ] **Step 1 : le test d'abord** (`capturer-code.cjs`, GET de production, réponses des offres et des accords remplacées par un jeu fictif) : formulaire avec une ligne à 25 % → « plafond 15 % : accord du siège » sous sa remise ; « Avant d'envoyer » : client complet, coûts, remise (« la demande d'accord part avec « Créer l'offre » »), marge face à 40 % ; fiche d'une offre en attente → « accord demandé le …, en attente », PDF désactivé avec sa raison ; offre refusée → le motif et « Demander l'accord du siège » ; offre accordée → vert ; « À corriger » liste « attend l'accord du siège » ; aucune erreur de page. Lancer : échoue.
- [ ] **Step 2 :** écrire.
- [ ] **Step 3 :** le script passe ; captures `code-offre-formulaire.png`, `code-offre-attente.png`.
- [ ] **Step 4 :** commit « Offres : « Avant d'envoyer » et le plafond de remise dans le tableau de bord ».

### Task 5 : les accords au portail Commercial

**Files:**
- Modify: `commercial/public/commercial/commercial.js`, `commercial/public/commercial/commercial.css` (une entrée « Accords de remise » dans le rail, avec sa pastille)
- Modify: `panel/docs/maquettes/commercial-repris-de-trooper/capturer-code.cjs` (la capture du portail)
- Modify: `commercial/CLAUDE.md`, `panel/CLAUDE.md` (une ligne chacun), `shared/deploy.trigger` NON (la livraison est la décision de Sam)

**Interfaces:**
- Consumes: `GET /commercial/accords`, `POST /commercial/accords/{id}`, `GET|PUT /commercial/accords/plafond`, `GET /commercial/alertes` (`accords`) (Task 3).
- Produces: la vue `#accords` du portail.

- [ ] **Step 1 : le test d'abord** (capture du portail, réponses remplacées) : pastille du rail = nombre en attente ; la liste (magasin, offre, client, total, remise demandée, demandée le) ; « Accorder » et « Refuser » ; « Refuser » exige un motif (le bouton reste désactivé sans) ; le champ du plafond (0 à 100, message si hors bornes) ; les décisions des 30 derniers jours en dessous. Lancer : échoue.
- [ ] **Step 2 :** écrire.
- [ ] **Step 3 :** le script passe ; capture `code-accords-siege.png` ; `php commercial/bin/tests_commercial.php` passe.
- [ ] **Step 4 :** commit « Commercial : les accords de remise des offres et le plafond du réseau ».
