# CLAUDE.md — trooper/ (Troop, l'assistant vocal du PDG · L'Atelier By)

Lire aussi le `CLAUDE.md` de la racine et `shared/CLAUDE.md`.

## Ce dossier (ajouté le 28/11/2026, demande de Sam : « push it on consultant bo, and online »)
- `public/trooper/` : la page mobile (onglets Trooper · Questions · Mémoire, roue des réglages) et son API à côté
  d'elle (`public/trooper/api/*.php`), servie à `/trooper/` (alias Apache de `shared/bin/deploy.sh`).
- `src/` : le code serveur (base, schéma, caractère, Claude, dépôts, outils, boucle, missions). Il ne se charge PAS
  dans l'API du cockpit (`trooper` n'est pas dans `DEPOT_DOMAINES`) : chaque fichier commence par
  `defined('TROOPER') || exit;`.
- `bin/worker.php` : un sous-agent, dans son propre processus (lancé par l'ordonnanceur de `src/missions.php`).
- `tests/e2e_trooper.php` : le test de bout en bout (faux serveur Claude `tests/faux_claude.php`, SQLite, vrais
  processus) : `php trooper/tests/e2e_trooper.php`. `tests/e2e_cockpit.php` : le mode cockpit sur une base MySQL de
  test (connexion du siège, clé d'erp_cles, sous-agents, Formation sur `tests/faux_cockpit.php`).

## Règles propres
- **Tables** : préfixe `troop_` (troop_reglages, troop_regles, troop_regles_hist, troop_conversations, troop_messages,
  troop_questions, troop_missions, troop_actions, troop_memoire, troop_depots, troop_classes, troop_api,
  troop_dossier), créées au premier appel (`src/schema.php`). Aucune autre table n'est écrite.
- **Lu dans le cockpit, jamais écrit** : `ceo_app_setting` (authSecret, authPasswordHash, réglage `anthropic`) et la
  clé `anthropic_api_key` / `anthropic_workspace_id` par `erpCle()` — le seul accès à `erp_cles`.
- **La Formation, en lecture et en écriture** (28/11/2026, Sam : « Troop est relié aussi à la formation, lecture et
  écriture ») : par l'API du cockpit, jamais dans les tables `for_` — outils `formation_lire` (GET) et
  `formation_ecrire` (POST, PUT, PATCH ; DELETE seulement après confirmation du PDG à l'écran), `src/outils.php`.
  Appel à `TROOPER_COCKPIT_URL` (défaut `http://127.0.0.1`) + `/formation/api/cockpit/formation/…`, en siège (cookie
  `cockpit_s` signé de 5 minutes). Chaque écriture est gardée dans `troop_actions` (genre `formation`). Les routes des
  tablettes (`/formation/sop/tablette/…`) sont refusées.
- **Le Marketing, en lecture seule** (28/11/2026, Sam : « relie aussi Troop au marketing en lecture ») : outil
  `marketing_lire`, GET sur l'API du cockpit (`TROOPER_COCKPIT_CHEMIN`, défaut `/consulant_bo`, + `/api/cockpit/…`) :
  `/marketing…`, `/fonds`, `/fidelite…`, `/promo…`, `/promotions…`, `/visibilite`, `/metadonnee…`. Les routes qui lancent
  un travail (`cron`, `sync`, `tick`, `webhook`, `test`, `generer`) sont refusées. Aucun outil n'y écrit.
- **Accès** : OUVERT pour le moment (28/11/2026, Sam : « retire le mot de passe pour le moment »), comme le cockpit.
  La connexion par le mot de passe du SIÈGE (même cookie signé `cockpit_s` que le cockpit) reste dans le code : la
  remettre = `TR_CONNEXION_EXIGEE = true` dans `src/base.php` (ou `TROOPER_CONNEXION=1`). Ouvert, n'importe qui qui a
  l'adresse parle à Troop avec la clé Claude, lit sa mémoire et écrit dans la Formation.
- **Dossier privé** : `/var/lib/consulant_bo/prive/trooper` (copies des dépôts GitHub, journal des sous-agents).
- **Même code que WSB** : la source est `projets/trooper/` du dépôt WSB (samsam2703MFC/WSB), où le même code tourne
  en projet `wsm` ; `src/base.php` reconnaît la maison (`tr_cockpit()`). Un changement se fait des deux côtés.
