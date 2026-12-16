# DIP : traduction NL ajoutée au DIP FR officiel — plan de réalisation

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** dans « Générer » du DIP, une case « Ajouter le DIP en néerlandais (traduction) » qui produit, après le dossier
FR officiel, le dossier NL complet marqué traduction sur chaque page, sans que la traduction prenne jamais la place du FR.

**Architecture:** une marque `traduction` sur `crm_documents` (lookups : regroupement, DIP officiel, e-mail d'étape,
suivi) ; la mention vit DANS le HTML du document (encadré + marqueur de pied extrait par le moteur PDF, donc l'empreinte
du cache change d'elle-même) ; la fenêtre « Générer » fait deux passes, FR puis NL, en réutilisant sa machinerie.

**Tech Stack:** React 18 + TypeScript (Vite, `recrutement/app/crm/web`), PHP 8.4 + MySQL (`recrutement/app/crm/api`),
wkhtmltopdf / Chromium côté serveur (`api/lib/docpdf.php`). Tests : `node --test --experimental-strip-types` (Node 22,
pas de dépendance ajoutée) et un script PHP en ligne de commande.

**Spec:** `recrutement/docs/superpowers/specs/2026-12-16-dip-traduction-nl-design.md`

Chemins ci-dessous relatifs à `recrutement/app/crm/` sauf mention.

## Global Constraints

- Le DIP français est TOUJOURS l'officiel ; un document NL de DIP généré à partir de maintenant est une traduction.
- Mention encadré (NL, texte fixe, jamais d'IA) : « Dit document is een vertaling van ons oorspronkelijk en officieel
  precontractueel informatiedocument (PID), opgesteld in het Frans. Alleen de Franse versie is rechtsgeldig; bij verschil
  tussen beide versies primeert de Franse tekst. »
- Pied de chaque page (NL) : « Vertaling — alleen de Franse versie van het PID is officieel. »
- Nom d'un document traduit : son nom NL habituel + « (vertaling) » ; PDF du dossier : « … - DIP (vertaling) ».
- Case cochée d'office si la fiche est en NL, décochée sinon ; non retenue d'une fois à l'autre.
- « Ajouter la traduction NL » : seulement sur un DIP FR généré ET pas encore remis (`dip_verrou` nul) ; jamais après.
- Les DIP NL générés AVANT ce changement (`traduction = 0`) ne sont ni renommés ni requalifiés.
- Pièces déposées du Registre légal (PDF joints) : pas de ligne « Vertaling ».
- Règles d'écran de `recrutement/CLAUDE.md` : texte en 400, pas de paragraphe d'aide (explication en `title=`), pas
  d'emoji en couleur ni U+FE0F, boutons secondaires blancs à filet, PDF relus page par page avant mise en ligne.
- CI : `npm run build` (tsc + vite) dans `web/`, `php -l` sur tout le PHP ; `php shared/bin/tests_cles_acces.php` reste vert.

## Review Focus

- **FR enregistré, NL qui échoue ou qu'on ferme en route** : le FR reste classé, le message le dit, « Ajouter la
  traduction NL » relance le NL seul (Task 5, Step 4).
- **FR et NL générés à moins de 10 minutes** : chaque annexe rejoint le DIP de SA langue/marque, jamais l'autre (Task 2).
- **Deux générations FR+NL coup sur coup** : « le dernier DIP » reste le FR le plus récent, la traduction la plus
  récente se range sous lui (Task 2, test `dipOfficiel`).
- **Version adaptée avec la case** : le NL porte les DEUX mentions (révision + traduction) (Task 3, test `contenuTraduit`).
- **Document NL sans `<h1>` ou page de garde sans `dip-couv-conf`** : l'encadré s'ajoute quand même en tête (Task 3).

---

### Task 1: Serveur — marque `traduction`, e-mail d'étape, suivi des contrats, pied du PDF

**Files:**
- Create: `api/lib/dip_traduction.php`
- Create: `recrutement/tools/tests-dip-traduction.php`
- Modify: `api/index.php` (auto-migration près de la colonne `lang`, l. ~2254 ; `document_save` l. ~5479 ;
  liste des documents l. ~3729/3747/3772 ; `stage_document_attachments` l. ~8539 ; `require_once` en tête)
- Modify: `api/lib/legal.php` (`legal_suivi`, requête l. ~767)
- Modify: `api/lib/docpdf.php` (`docpdf_pied_html` l. 157 et ses appels l. 329, 388)

**Interfaces:**
- Produces (PHP, `api/lib/dip_traduction.php`, sans accès base) :
  - `const DIPT_PIED_CLASSE = 'doc-traduction-pied';`
  - `dipt_cle_envoi(int $templateId, string $code, string $name, bool $traduction): string` — la clé de
    `stage_document_attachments` : celle d'aujourd'hui (modèle, + n° d'avenant) suivie de `|t` si traduction.
  - `dipt_pied(string $html): array` → `[string $texte, string $htmlSans]` : le texte du premier
    `<p class="doc-traduction-pied">…</p>` (entités décodées, balises retirées) et le HTML sans ce paragraphe ;
    `['', $html]` sans marqueur.
- Produces (base / API) : colonne `crm_documents.traduction TINYINT(1) NOT NULL DEFAULT 0` ; `POST /documents` lit
  `traduction` (bool) ; chaque document listé porte `traduction: boolean`.
- Produces (`docpdf.php`) : `docpdf_pied_html(string $paraphe, int $decalage = 0, int $total = 0, bool $sansPremiere = false, string $traduction = ''): string`
  — une ligne de `$traduction` (7 pt, `#8A847C`) au-dessus du paraphe / « n / N », sur TOUTES les pages (page de garde
  comprise, même quand le paraphe y est masqué).

- [ ] **Step 1: Write the failing test** `recrutement/tools/tests-dip-traduction.php` (charge `app/crm/api/lib/dip_traduction.php`, `assert`-style avec compteur d'échecs, `exit(1)` si échec) :
  - `dipt_cle_envoi(12, 'dip', 'DIP — Jan', false) === '12'` ; `dipt_cle_envoi(12, 'dip', 'PID — Jan (vertaling)', true) === '12|t'` ;
  - `dipt_cle_envoi(40, 'avenant-contrat', 'Avenant n° 2 — Jan — Dour', false) === '40|Avenant n° 2'` ;
  - `dipt_pied('<p>x</p><p class="doc-traduction-pied">Vertaling — alleen de Franse versie van het PID is officieel.</p>')`
    rend `['Vertaling — alleen de Franse versie van het PID is officieel.', '<p>x</p>']` ;
  - `dipt_pied('<p>x</p>') === ['', '<p>x</p>']`.
- [ ] **Step 2: Run** `php recrutement/tools/tests-dip-traduction.php` — Expected: échec (fichier lib absent).
- [ ] **Step 3: Implement** `api/lib/dip_traduction.php` ; `require_once` dans `index.php` et `docpdf.php`.
- [ ] **Step 4: Run** le test — Expected: `OK` et code 0.
- [ ] **Step 5: Brancher le serveur**
  - Auto-migration `traduction` à côté de celle de `lang` ; `document_save` écrit `!empty($b['traduction']) ? 1 : 0` ;
    listes de documents : `'traduction' => !empty($r['traduction'])` (colonne lue avec `d.traduction`).
  - `stage_document_attachments` : `$cleDoc` = `dipt_cle_envoi(...)` (sélectionner `traduction` dans la requête) →
    le dernier FR ET la dernière traduction partent tous deux.
  - `legal_suivi` : ignorer `traduction = 1` (dates « DIP généré » / « contrat généré » = FR seul ; la sous-requête de
    l'annexe 7 aussi).
  - `docpdf.php` : là où le paraphe est extrait du HTML (l. ~329 et ~388), extraire aussi le pied avec `dipt_pied` et le
    passer en 5e argument de `docpdf_pied_html`. Le moteur Chromium (sans `--footer-html`) : la même ligne en
    `position: fixed; bottom` dans le HTML rendu (style injecté avec le paraphe).
- [ ] **Step 6: Verify** `find recrutement/app -name '*.php' -print0 | xargs -0 -n1 php -l | grep -v '^No syntax'` — Expected: rien ; test PHP toujours OK.
- [ ] **Step 7: Commit** `git commit -m "CRM : marque traduction des documents, pied de page et envoi du DIP FR + traduction"`

### Task 2: Front — DIP officiel et regroupement par langue

**Files:**
- Create: `web/src/dipTraduction.ts` (aucun import hors `import type`)
- Create: `web/tests/dipTraduction.test.ts` (hors `include` de tsconfig : `node:test` n'a pas de types installés)
- Modify: `web/src/api.ts` (`DocItem.traduction?: boolean`, `saveDocument` accepte `traduction?: boolean`)
- Modify: `web/src/DocumentsGeneres.tsx` (`dossiersDe`, `dernierDip`, libellé « Traduction NL »)
- Modify: `web/src/AssistantContrat.tsx` (`dossierDip` l. 191)

**Interfaces:**
- Produces (`dipTraduction.ts`) :
  - `estTraduction(d: { traduction?: boolean }): boolean`
  - `memeVersion(a: { lang?: string; traduction?: boolean }, b: { lang?: string; traduction?: boolean }): boolean` —
    vrai si même marque traduction ET même langue (`''` ≡ `'fr'`).
  - `dipOfficiel<T extends { principal: { traduction?: boolean }; tpl?: { code?: string } | null }>(l: T[]): T | null` —
    le premier dossier `dip` non traduit (la liste est déjà triée du plus récent au plus ancien).
  - `traductionDe<T extends …>(l: T[], fr: T): T | null` — le dossier `dip` traduit le plus récent créé APRÈS `fr`.
- `dossiersDe` : une annexe ne rejoint qu'un principal pour lequel `memeVersion(principal, annexe)`.

- [ ] **Step 1: Write the failing tests** `web/tests/dipTraduction.test.ts` (`import { test } from 'node:test'`, `assert from 'node:assert/strict'`, import `'../src/dipTraduction.ts'`) :
  - `memeVersion({lang:'nl',traduction:true},{lang:'nl',traduction:true}) === true` ; `({lang:'fr'},{lang:'nl',traduction:true})` → false ; `({lang:''},{lang:'fr'})` → true ;
  - `dipOfficiel([traduitRecent, frRecent, frAncien])` rend `frRecent` ; `dipOfficiel([traduit])` rend `null` ;
  - `traductionDe([traduitRecent, frRecent], frRecent)` rend `traduitRecent` (createdAt postérieur) ; une traduction
    plus ancienne que le FR → `null`.
- [ ] **Step 2: Run** `cd recrutement/app/crm/web && node --test --experimental-strip-types tests/` — Expected: FAIL (module absent).
- [ ] **Step 3: Implement** `dipTraduction.ts` (signatures ci-dessus), puis `DocItem.traduction`, `dossiersDe`
  (filtre `memeVersion` dans `cands`), `dernierDip = dipOfficiel(dossiers)`, `dossierDip = dipOfficiel(dossiersDe(...))`.
  Dans la liste (`DocumentsGeneres`), le dossier traduit s'affiche juste sous son FR, titre « Traduction NL » au lieu de « DIP ».
- [ ] **Step 4: Run** les tests puis `npm run build` — Expected: PASS, build sans erreur.
- [ ] **Step 5: Commit** `git commit -m "CRM : le DIP officiel est toujours le français, annexes regroupées par langue"`

### Task 3: Front — la mention dans le document

**Files:**
- Modify: `web/src/dipTraduction.ts`, `web/tests/dipTraduction.test.ts`
- Modify: `web/src/docmerge.ts` (`applyLayout` : style d'impression du pied pour « Imprimer » du navigateur)

**Interfaces:**
- Produces :
  - `MENTION_TRADUCTION_NL: string` (texte de l'encadré, Global Constraints) ; `PIED_TRADUCTION_NL: string` (pied).
  - `nomTraduit(nom: string): string` → `nom + ' (vertaling)'` (sans doublon si déjà présent).
  - `avecMentionTraduction(code: string, h: string): string` : `dip-page-garde` → encadré inséré avant
    `<p class="dip-couv-conf">` (sinon en tête) ; `dip` → après le premier `<h1>…</h1>` (sinon en tête) ; tout autre
    document → rien en tête. Dans TOUS les cas, ajoute à la fin `<p class="doc-traduction-pied">` + `PIED_TRADUCTION_NL` + `</p>`.
    Style de l'encadré : celui de `mentionRevision` (filet bordeaux `#8D1D2C` 2,5 pt, 10 pt) ; sur la page de garde,
    classe `dip-couv-conf`.

- [ ] **Step 1: Write the failing tests** :
  - `avecMentionTraduction('dip', '<h1>PID</h1><p>a</p>')` : l'encadré suit `</h1>`, une seule fois, et le HTML finit par
    `<p class="doc-traduction-pied">Vertaling — alleen de Franse versie van het PID is officieel.</p>` ;
  - `('dip-page-garde', '<div><p class="dip-couv-conf">X</p></div>')` : encadré juste avant `<p class="dip-couv-conf">` ;
  - `('dip', '<p>sans titre</p>')` : encadré en tête ;
  - `('dip-annexe-3', '<p>a</p>')` : pas d'encadré, le pied seul ;
  - test `contenuTraduit` : appliquer d'abord le texte de révision (une chaîne `<p>REV</p>` insérée après `</h1>`), puis
    `avecMentionTraduction` : les deux mentions sont présentes ;
  - `nomTraduit('PID — Jan')` = `'PID — Jan (vertaling)'` ; `nomTraduit('PID — Jan (vertaling)')` inchangé.
- [ ] **Step 2: Run** les tests — Expected: FAIL.
- [ ] **Step 3: Implement** ; dans `applyLayout`, à l'écran `.doc-traduction-pied` est masqué, à l'impression il est
  répété en bas de chaque feuille (comme `.doc-paraphe`, position fixe).
- [ ] **Step 4: Run** tests + `npm run build` — Expected: PASS.
- [ ] **Step 5: Commit** `git commit -m "CRM : mention de traduction sur la page de garde, en tête du PID et en pied de page"`

### Task 4: « Générer » — la case et les deux passes

**Files:**
- Modify: `web/src/GenererDossier.tsx`

**Interfaces:**
- Consumes : `avecMentionTraduction`, `nomTraduit`, `saveDocument({ …, traduction: true })`.
- Produces : nouvelle prop `traductionSeule?: boolean` (Task 5 l'emploie) — n'exécute que la passe NL.

Comportement (pour `estDip`, i.e. `modele.code === 'dip'` ; les autres modèles ne changent pas) :
- Case « Ajouter le DIP en néerlandais (traduction) » dans l'en-tête, près du sélecteur FR | NL (info-bulle : « Le
  français reste le DIP officiel ; le néerlandais est une traduction, marquée sur chaque page »). État initial :
  `cand?.lang === 'nl'`. Avec `traductionSeule` : la case est remplacée par le libellé « Traduction NL » et la langue
  est NL.
- Pour un DIP, `langDoc` ne fixe plus la langue enregistrée : la passe 1 enregistre toujours en FR. Implémentation
  choisie : la passe 1 force `setLangDoc('fr')` et attend `pretAGenerer` avant d'enregistrer si l'aperçu était en NL.
- `generer()` : passe FR (code actuel) ; si la case est cochée et aucun PDF FR en échec : `setLangDoc('nl')`, attendre
  `pretAGenerer` (même signal que le mode express, délai max 120 s puis message), puis enregistrer chaque document avec
  `body = applyLayout(layout, avecMentionTraduction(d.code, contenu(d)), 'nl')`, `name = nomTraduit(...)`,
  `lang: 'nl'`, `traduction: true`, `revision` inchangé ; puis `preparerPdf` de chacun.
- Le bandeau « textes restés en français » (existant) reste visible pendant la passe NL.
- Fin : « ✓ DIP FR + traduction NL générés — N documents » ; express / version adaptée : deux téléchargements, le FR
  (`nomPdfExpress()`) puis le NL (`nomPdfExpress() + ' (vertaling)'`). `onDone` reçoit les ids FR puis NL.
- Échec ou délai dépassé dans la passe NL : la fenêtre reste ouverte, message « Le DIP français est classé ; la
  traduction NL n'a pas pu être générée : <raison> » et bouton « Réessayer la traduction NL » (= passe NL seule).

- [ ] **Step 1: Implement** la case, le `generer` en deux passes, `traductionSeule`.
- [ ] **Step 2: Verify** `npm run build` — Expected: OK.
- [ ] **Step 3: Verify à la main** (`run` : `npm run dev` + API locale si disponible, sinon Playwright sur l'aperçu) :
  candidat NL → case cochée ; FR → décochée ; « Générer » enregistre 2 × N documents, les NL nommés « (vertaling) ».
- [ ] **Step 4: Commit** `git commit -m "CRM : Générer le DIP — case « Ajouter le DIP en néerlandais (traduction) »"`

### Task 5: « Ajouter la traduction NL » sur un DIP FR pas encore remis

**Files:**
- Modify: `web/src/DocumentsGeneres.tsx` (prop `onTraduire?: (d: DossierGenere) => void`)
- Modify: `web/src/App.tsx` (état `genDossier` : `traductionSeule?: boolean` ; branchements l. ~3642 et ~5256)
- Modify: `web/src/AssistantContrat.tsx` (l. ~818, même règle que `onMettreAJour`)

- [ ] **Step 1: Implement** le bouton « Ajouter la traduction NL » à côté de « ↻ Mettre à jour », seulement sur
  `dipOfficiel(dossiers)`, quand `traductionDe(dossiers, fr)` est nul et que le DIP n'est pas remis (dans l'assistant :
  `!verrou` ; ailleurs : `onTraduire` passé seulement si le verrou est nul — lire `verrouDip` comme le fait déjà le code).
  Il ouvre « Générer » avec `traductionSeule: true`, `express: true`.
- [ ] **Step 2: Verify** `npm run build` ; `POST /documents` d'un DIP NL `traduction: true` sur un candidat remis →
  409 `dip_verrou` (comportement serveur actuel, vérifié en lisant `index.php` l. ~16201 : aucune exception à ajouter).
- [ ] **Step 3: Verify à la main** : DIP FR sans traduction → bouton visible → traduction seule générée, rangée sous le
  FR ; DIP remis → bouton absent.
- [ ] **Step 4: Verify (Review Focus)** : fermer la fenêtre pendant la passe NL → le FR est classé, le bouton apparaît sur
  la liste et relance le NL seul.
- [ ] **Step 5: Commit** `git commit -m "CRM : ajouter la traduction NL d'un DIP pas encore remis"`

### Task 6: PDF relus et mémo du projet

**Files:**
- Modify: `recrutement/CLAUDE.md` (section DIP : la règle FR officiel, la case, la marque `traduction`, la mention, les
  endroits qui prennent le DIP officiel, l'e-mail d'étape, « avant la remise » seulement)

- [ ] **Step 1: Verify les PDF** : rendre un DIP NL traduit et une annexe par `docpdf_rendre` (wkhtmltopdf si présent
  dans le conteneur, sinon le moteur Chromium : `/opt/pw-browsers/chromium`) ; `pdftoppm -r 50` et relire : la ligne
  « Vertaling — … » sur chaque page (page de garde comprise), le paraphe et « n / N » intacts, pas de débordement du pied.
  Si wkhtmltopdf n'est pas disponible ici, le dire et prévoir la relecture par le workflow `recrutement-relire-pdf.yml`
  après mise en ligne.
- [ ] **Step 2: Mettre à jour** `recrutement/CLAUDE.md`.
- [ ] **Step 3: Commit et push** `git push -u origin claude/serene-franklin-k03uan`
