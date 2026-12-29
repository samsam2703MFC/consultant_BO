# Proposer un horaire : plan d'exécution

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** les conditions de chacun sur sa fiche, puis un horaire de la semaine calculé sur le CA, les postes et ces conditions.

**Architecture:** `panel/src/equipe_horaire.php` porte tout le calcul (créneaux, placement, raisons) en fonctions sans lecture, et trois routes. L'assistant de la semaine (`equipe.js`) s'en sert comme base ; le Spécialiste R.H. lit le même calcul côté serveur.

**Tech Stack:** PHP 8 sans dépendance, JS sans build, Playwright pour le banc.

**Spec:** `docs/superpowers/specs/2026-12-29-proposition-horaire-design.md` (validée le 29/12/2026 : « Coder la maquette »).

## Global Constraints

- Lectures par l'API de TF Buddy ; écriture : la seule `POST /dashboard/equipe/semaine/creer`, compte du magasin.
- Option `proposition` éteinte par défaut ; éteinte, ni onglet, ni carte, ni route (403 motif `option`).
- Conditions chiffrées (`profilChiffrer`), lues par une session du magasin ou du siège seulement ; jamais dans le journal, jamais envoyées au modèle d'IA.
- Mêmes données, même horaire (graine fixe, pas d'horloge dans le calcul).
- Textes neutres (« Seul·e »), écran sobre, couleurs par jetons. L'écran ne dit jamais que l'horaire est légal.
- Les réponses existantes gardent leurs champs (un onglet pas rechargé marche encore).

## Review Focus

1. Aucune fiche remplie : l'horaire sort quand même ; le comptoir où l'on serait seul reste vide et dit pourquoi.
2. Magasin sans N-1 ni ticket : créneaux tirés de l'habitude, sans renfort ; sans rien du tout, la carte est grisée avec la raison.
3. Semaine déjà entamée ou déjà remplie : rien dans le passé, rien en double, les services en place comptent (heures, repos, comptoir).
4. Personne sans poste, ou condition qui vise quelqu'un parti : ignorée sans casser, et nommée.
5. L'app employés change après la correction du magasin : signalé, rien d'écrasé.

---

### Task 1 : le calcul

**Files:** Create `panel/src/equipe_horaire.php`, `panel/bin/tests_equipe_horaire.php`.

**Interfaces (produit):**
- `eqhConditions(?array $gardees, ?array $app): array` → `{mat, am (7 lettres O/E/J), hMin, hMax, jours, weekends, seul, ouvrir, fermer, avec, jamaisAvec, remarque}` et `remplie`.
- `eqhCreneauxJour(array $J): array` → `[{j, date, de, a, section, role: base|production|renfort, ouvre, ferme}]`.
- `eqhHabitude(array $jours): array` → créneaux habituels d'un jour de semaine, par section.
- `eqhPlacer(array $personnes, array $creneaux): array` → `{X: [i => id|0], motifs: [i => [id => [motif, autre]]]}`.
- `eqhPourquoi(array $raisons): string`.

- [ ] Tests, un par règle jamais forcée : poste, jamais, absence, seul, ouvrir, fermer, jamais avec (dans les deux sens), max d'heures, max de jours, week-ends, 11 h de repos (veille et lendemain hors semaine compris), un service par jour. Chacun : la même équipe sans la règle tient le créneau ; avec, il reste vide et `motifs` porte la règle.
- [ ] Tests de l'ordre au mieux : heures minimum avant « à éviter » avant poste principal avant « de préférence avec » avant partage.
- [ ] Tests des créneaux : 07:00–19:00 → 06:45–13:00 et 12:45–19:15 ; 07:30–13:30 → un seul ; jour fermé → aucun comptoir ; renfort à la pointe seulement si le budget le permet ; ce qui est déjà tenu n'est pas redemandé.
- [ ] Test : deux appels, deux résultats identiques ; 30 créneaux et 20 personnes en moins de 3 s.
- [ ] Écrire, faire passer, commit.

### Task 2 : la fiche et les routes

**Files:** Modify `equipe_horaire.php`, `equipe.php` (option, `eqpOptionsRoute`, `eqpRoute`), `equipe_chiffre.php` (`eqcGarde`), `shared/public/api/index.php`.

**Interfaces (produit):**
- `GET/POST /dashboard/equipe/personne/horaire` → `{id, conditions, remplie, app: {mat, am}|null, appChange: [{jour, moment, avant, apres}], maj}`.
- `GET /dashboard/equipe/semaine/proposer?shop=&du=&absents=` → `{du, services: [{cle, employe, date, de, a, section, sectionNom, role}], trous: [{cle, …, pourquoi, choix: [{id, dit}]}], souhaits: [{employe, date, moment, dit}], fiches: {vides: [nom]}, sansPoste: [nom], conditions: {id: {hMin, hMax}}, motif}`.
- `eqhSemaine(int $shop, string $du, array $absents): array`, `eqhResume(array $R, array $P): array`.

- [ ] Tests : option éteinte → 403 ; sans session → 401 ; autre magasin → 403 ; bornes (heures de > à, lettre inconnue, 8 jours) → 422 ; ce qui est gardé est chiffré ; le journal ne porte aucune condition ; préremplissage et signalement de l'app ; semaine entamée ; Review Focus 1 à 5.
- [ ] Écrire, faire passer, `python3 panel/tools/dashboard-api-index.py`, commit.

### Task 3 : les écrans de Mon équipe

**Files:** Modify `equipe.js`, `equipe.css`, `panel/tools/videos/mocks/20_equipe.js`.

- [ ] Onglet « Horaire » (maquette `apres-1`), carte « Proposer un horaire » (`apres-2`), étape « L'horaire proposé » (`apres-3`) avec « Choisir quelqu'un » et le recalcul à chaque absent.
- [ ] `window.DashEquipe.proposer(du)` ouvre l'étape 2 sur cette semaine.
- [ ] La fausse API appelle le vrai calcul PHP (`panel/tools/videos/horaire_demo.php`), pas une copie.
- [ ] Banc Playwright : `panel/tools/essai-horaire.cjs` (cocher, enregistrer, proposer, absent, choisir, créer), commit.

### Task 4 : le Spécialiste R.H.

**Files:** Modify `assistant_magasin.php`, `assistant_agents.php`, `dashboard.js` ; tests `tests_assistant_agents.php`.

**Interfaces:** le modèle remplit `horaire: {demande: non|oui, semaine: AAAA-MM-JJ|""}` (fin de `amSchema`) ; la réponse porte `horaire` (`eqhResume`) et un résumé écrit par le serveur.

- [ ] Tests : un autre agent ne rend jamais d'horaire ; option éteinte → phrase qui le dit ; aucune condition dans ce qui est gardé ou renvoyé au modèle.
- [ ] Écrire, écran (maquette `apres-4`), commit.

### Task 5 : vérifier et dire

- [ ] Toute la suite (`*/bin/tests_*.php`, noms globaux, chargement, couleurs), captures `code-*.png`, `LISEZMOI.md`, état de la spec, `panel/CLAUDE.md`, relecture du diff par un agent neuf, push.
