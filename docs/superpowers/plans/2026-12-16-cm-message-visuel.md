# Le message du magasin sur le visuel — plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** dessiner la phrase de Trooper sur le visuel du post « message du magasin », dans trois mises en page au choix.

**Architecture:** le Marketing dessine (trois aperçus, puis la mise en page choisie à la programmation) ; le cockpit relaie
la phrase et le bandeau gardés, garde les trois aperçus et le choix ; l'écran montre trois cartes.

**Tech Stack:** PHP 8.3 (Marketing Social, cockpit), JS sans framework (`dashboard.js`), rsvg-convert.

**Spec:** `docs/superpowers/specs/2026-12-16-cm-message-visuel-design.md` ; maquette `panel/docs/maquettes/cm-message-visuel/`.

## Global Constraints

- Mises en page : `vitrine` (fond `creme`), `mot` (`abricot`), `rdv` (`noir`) ; Vitrine par défaut.
- Phrase : 60 caractères au plus ; bandeau : 40 ; ni `€`, ni `%`, ni lien (`http`, `www.`), ni `@`, ni `#`.
- Rien du navigateur n'entre dans une image ; le choix est un nom de mise en page de la liste, rien d'autre.
- Couleurs de `dashboard.css` : jetons seulement (`php panel/bin/tests_couleurs_dashboard.php`).
- Un Marketing d'avant (sans `images`) : l'écran d'avant, une image.

## Review Focus

- Un onglet pas rechargé qui programme sans `mise` → la Vitrine (pas de 422).
- Une annonce gardée avant cette version (sans `images`) → l'écran d'avant, « Programmer ce post » marche.
- Une phrase d'une seule ligne → la photo reste à la place de deux lignes (Vitrine et Rendez-vous).
- Halle (Page en néerlandais) → la phrase en néerlandais (consigne de Trooper).
- Un `mise` inconnu (`selection`) au cockpit → 422 avant tout appel au Marketing.

---

### Task 1: Marketing — l'annonce sur le dessin et les trois aperçus

**Files:** Modify `marketing/app/api/social/src/visuel_affiche.php`, `agentboutique.php`, `agentannonce.php` ;
Test `marketing/app/api/social/bin/tests.php` (section « annonce »).

**Interfaces:**
- Produces: `socVaAnnonce(array $d, array $annonce, ?array $prod, array $shop, string $L, string $mise): array` ;
  `sfAbPrete(..., array $sources = [], ?array $annonce = null)` (`$n['annonce']` avant le dessin) ;
  `sfAnVisuelTexte(mixed $titre, mixed $bandeau): array` → `[titre, bandeau]` ou HttpError 422 ;
  `SF_AN_MISES = ['vitrine', 'mot', 'rdv']`.
- `apercu {produit, promotion, titre?, bandeau?}` → `{image, erreurs, jour, canaux}` + avec `titre` : `images {vitrine, mot, rdv}`, `mises`.
- `programmer {…, mise?, bandeau?}` : dessine `mise` (Vitrine par défaut ; hors liste : 422) avec la phrase ; `trooper.mise` gardé.

- [ ] Tests (recette) : `apercu` avec `titre` rend trois `data:image/` ; sans `titre`, ni `images` ni changement ; `titre`
  avec `€` → 422 ; `programmer` avec `mise: 'mot'` → le post garde `trooper.mise === 'mot'` ; `mise: 'selection'` → 422.
- [ ] `socVaAnnonce` : Vitrine et Rendez-vous `accroche` = nom court (avant « - »/« – »), `titre` = phrase, `titreDeux`
  (la place de deux lignes) ; Vitrine `bandeau` = bandeau + « · Ouvert <heures> » s'il tient (860 px à 22), sinon le
  bandeau ; Rendez-vous `periode` = bandeau s'il y en a un ; Mot `mot` = phrase, `titre` = nom court.
- [ ] `socVaSvg` (Vitrine) et `socVaSvgRdv` : avec `titreDeux`, `$y = max($y, $y0 + 178)` après le titre.
- [ ] `socVaSvgMot` : « » » seul sur la dernière ligne → le dernier mot descend avec lui.
- [ ] Banc : `php panel/docs/maquettes/cm-message-visuel/banc/rendre_code.php …` rend les trois par `socVaPost` (le code).
- [ ] Commit.

### Task 2: Trooper — la phrase dans la langue de la Page

**Files:** Modify `trooper/src/annonces_boutique.php` (la consigne du titre).

- [ ] « Le titre du visuel : … dans la première langue de la liste (celle de la Page) » ; `php trooper/tests/…` qui
  couvrent les annonces passent.
- [ ] Commit.

### Task 3: Cockpit — relais, garde, choix

**Files:** Modify `panel/src/assistant_annonce.php` ; Test `panel/bin/tests_assistant_annonce.php`.

**Interfaces:**
- Consumes: Task 1 (`images`, `mise`).
- Produces: `AGN_MISES = ['vitrine', 'mot', 'rdv']` ; `agnEcran` rend `images` ; `programmer {…, mise?}` → `programme.mise`.

- [ ] Tests : l'aperçu part avec `titre` et `bandeau` ; `images` gardées (une clé hors liste ou pas `data:image/` écartée) ;
  sans `images` : comme avant ; `programmer` envoie `mise` et `bandeau` ; sans `mise` → `vitrine` ; `mise: 'selection'` → 422
  sans appel ; `mise: 'mot'` quand seule la Vitrine est gardée → 422.
- [ ] Code ; `php panel/bin/tests_assistant_annonce.php` passe.
- [ ] Commit.

### Task 4: Écran — trois cartes au choix

**Files:** Modify `panel/public/dashboard/dashboard.js` (`iaAnnBloc`, `iaAnnCharte`, `iaAnnLier`, `iaAnnProgrammer`),
`panel/public/dashboard/dashboard.css` (`.ia-ann-ms`, `.ia-ann-m`).

- [ ] `IAN_MISES` (nom, une ligne) ; `A.mise` (gardé de `prog.mise`, sinon `vitrine`) ; un clic `[data-iaannmise]` choisit
  et redessine le bloc ; « Programmer ce post · <nom> » ; `mise` part avec le clic ; « La phrase de l'image » dans la charte
  conforme ; avec une seule image : l'écran d'avant.
- [ ] `node --check`, `php panel/bin/tests_couleurs_dashboard.php`, gestes au banc (capture `code-*.png` dans la maquette).
- [ ] Docs : `panel/CLAUDE.md` (« Le message du magasin »), section « Code » du `LISEZMOI.md` de la maquette.
- [ ] Commit, push sur la branche de la session.
