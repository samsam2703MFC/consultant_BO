# Assistants du parcours Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Deux assistants — candidat (contact → DIP) et candidat franchisé (DIP → ouverture) — où chaque geste est celui de la fiche.

**Architecture:** Les gestes de la fiche sont des fermetures d'`App.tsx` liées au dossier ouvert (`wizCand`). On extrait le paquet de props de `ficheEl` dans `actionsFiche(w, wi)` ; la fiche et les assistants le lisent. Ouvrir un assistant ouvre le dossier (`ouvrirParcours`) avec `assistantMode` : la fiche n'est pas dessinée, ses fenêtres (aperçu 260, Écrire 250, RDV 265, arrêt 250, Générer) s'ouvrent au-dessus de l'assistant (230).

**Tech Stack:** React 18 + TypeScript (Vite), PHP 8 (API du CRM). Pas de suite de tests : vérification = `tsc -b`, `vite build`, `php -l`, contrôle Playwright sur une base locale.

**Spec:** `docs/superpowers/specs/2026-12-12-assistants-parcours-design.md`

## Global Constraints

- Design system v2 : Gotham UI 400 (700 seulement pour un chiffre-clé), jetons de `styles.css`, rectangles 6/8/12 px, badges en colonnes de largeur fixe, aucun texte d'aide (info-bulles `title=`), aucun emoji en couleur ni U+FE0F.
- Couches : assistant 230 ; toute fenêtre ouverte depuis lui ≥ 250 ; Échap ferme une couche à la fois.
- Aucun geste recopié : un bouton de l'assistant appelle la prop de `actionsFiche` correspondante.
- Étape « DIP » = première étape dont le nom contient le mot « DIP » ; « Signature » = `/\bsignature\b/` sans accents ; « Formation » = première étape dont le nom contient le mot « formation ».

## Review Focus

- Dossier ARRÊTÉ ouvert dans un assistant : « Valider » absent, « Rouvrir le parcours » proposé (comme la fiche).
- Changer de candidat dans la liste de l'assistant : le dossier ouvert (`wizCand`) suit, sinon les gestes visent l'ancien candidat.
- « Ouvrir la fiche ↗ » puis fermer la fiche : on revient à l'assistant, le dossier reste ouvert.
- Étape consultée ≠ étape en cours : « Valider » seulement sur l'étape en cours ; les cases de l'étape consultée restent cochables (comme la fiche).
- Parcours sans étape « DIP » : l'assistant candidat couvre tout le parcours et l'assistant franchisé dit qu'il n'y a pas d'étape DIP.

---

### Task 1: Pièces communes de la fiche (sans changer la fiche)

**Files:** Create `app/crm/web/src/FicheBlocs.tsx` · Modify `FicheCandidat.tsx`

**Interfaces — Produces:**
- `PanneauAppel({ nom, cases, busy, onRappelTraite, resumeAppel, onFermer })` — le bloc « Que s'est-il passé ? » (issue, dicter, relance, Enregistrer), état interne.
- `CarteACocher` (déplacée telle quelle, exportée) et `BlocModeles` (exportée).

- [ ] Déplacer, exporter, faire importer par `FicheCandidat` ; `tsc -b` sans erreur ; la fiche se rend à l'identique (capture avant / après).
- [ ] Commit.

### Task 2: `actionsFiche` et le mode assistant dans App

**Files:** Modify `App.tsx`

**Interfaces — Produces:** `type ActionsDossier` (exporté de `FicheBlocs.tsx`) = les props d'action de `FicheCandidat` (`onEncore, onRamener, onStop, onCloturer, onRouvrir, bloque, cases, onCase, delai, onEcrire, onRdv, onNote, onPlanifier, rappel, onRappelTraite, resumeAppel, onFranchises, onRenvoyer, onRenvoyerForm, onRemplir, modeles, onGenerer, generes, immersion, forms, retenir, qui, busy`) + `vueIdx` ; `actionsFiche(w, wi): ActionsDossier` dans App ; état `assistantMode: 'candidat' | 'franchise' | null` ; `ouvrirAssistant(idx, mode)`.

- [ ] `ficheEl` = `<FicheCandidat {...actionsFiche(w, wi)} …/>` ; `ficheEl(false)` non rendue quand `assistantMode` ; « Ouvrir la fiche ↗ » pose `ficheSurAssistant` (fiche rendue au-dessus, son ✕ revient à l'assistant sans `fermerParcours`).
- [ ] Bouton « ✦ Assistant » dans l'en-tête de la fiche (prop `onAssistant`) : candidat avant l'étape DIP, franchisé sinon ; barre de commande « Assistant du dossier ».
- [ ] Commit.

### Task 3: Règle « Formation » (serveur + écran)

**Files:** Modify `api/lib/guides.php`, `web/src/VueGuides.tsx`, `App.tsx`

- [ ] `GD_REGLES_DEFAUT` + `'formation' => true` ; `gd_etat` rend `formation: { requis: int, valides: int, manque: int[] }` — bloc requis = a un point de phase `pre` ; validé = `valide_le` posé et ses points bloquants `pre` acquis (`fmt_bloq_de`, `fmt_etat_point`).
- [ ] `raisonGuides(etat, 'formation')` → « Blocs d'avant l'ouverture : 7/9 validés (8, 9 à valider). » ; `quoiGuides` reconnaît `/\bformation\b/` ; interrupteur « Formation » avec les autres règles (Pack et examen).
- [ ] `php -l`, `tsc -b` ; commit.

### Task 4: Assistant candidat

**Files:** Create `app/crm/web/src/AssistantCandidat.tsx`, `PanneauEtape.tsx` · Modify `App.tsx`

**Interfaces — Produces:** `PanneauEtape({ c, stages, i, a: ActionsDossier, dedie?: ReactNode })` — qui, cases (`CarteACocher`), e-mail/SMS de l'étape (« ↻ Renvoyer »), rendez-vous, questionnaires (renvoyer / saisir / lire), documents (`BlocModeles` + `generes`), appel (`PanneauAppel`), écrire, pied (↩ précédente · Valider + `bloque`/`delai` · ★ Retenir · ⛔ Arrêter / Rouvrir).

- [ ] Rail = étapes `0 … dipIdx-1` (tout le parcours sans DIP), frise datée (`dateEtape`), « Aujourd'hui », sous-lignes des cases.
- [ ] Panneaux dédiés au nom : premier contact / dossier reçu (appel, écrire, questionnaire, franchisés), découverte (rendez-vous), immersion (`a.immersion`), analyse (avis + cases) ; dernière étape validée → `ouvrirAssistant(idx, 'franchise')`.
- [ ] Contrôle Playwright ; commit.

### Task 5: Assistant candidat franchisé (étapes réelles jusqu'à l'ouverture)

**Files:** Modify `AssistantContrat.tsx`, `App.tsx`, `VueFranchises.tsx`, `VueContrats.tsx`

- [ ] App rend l'assistant (prop `a: ActionsDossier`) ; Franchisés et Contrats l'ouvrent par `ouvrirAssistant`. Changer de candidat → `ouvrirAssistant`.
- [ ] Sections : DIP+annexes et Remise = étape DIP · 31 jours = étape Bail (+ bail de l'emplacement `GET /baux`) · Contrat et Signature = étape Signature · Countdown ; chacune se termine par le `PanneauEtape` de son étape réelle.
- [ ] Après la signature, une entrée de rail par étape réelle suivante (Montage financier : cases société ; Formation : blocs `GET /formation/suivi`, relance formateur `POST /formation/envoyer`, rapport ; Journée test & examen : `GET /guides/etat`, `POST /examens/ouvrir` ; Soft opening, Ouverture : attestation, équipe), chacune avec `PanneauEtape`.
- [ ] Contrôle Playwright ; commit ; mémo CLAUDE.md.
