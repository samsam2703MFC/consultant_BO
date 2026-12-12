# Sélecteur des quatre portails — plan d'implémentation

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** une liste déroulante Marketing · Recrutement · Formation · Pilotage en tête du rail de Formation, du cockpit et du CRM.

**Architecture:** `/acces/moi` rend, pour le siège, `portails` ; un composant vanilla (deux copies identiques) le
rend dans les rails du cockpit et de Formation ; le CRM a son équivalent React, adresses par `GET /settings`.

**Tech Stack:** PHP 8 (sans framework), JavaScript sans build (cockpit, Formation), React + TypeScript (CRM).

**Spec:** `docs/superpowers/specs/2026-12-12-selecteur-portails-design.md`

## Global Constraints
- Ordre : Marketing · Recrutement · Formation · Pilotage ; clés `marketing`, `recrutement`, `formation`, `pilotage`.
- Siège seulement : `portails` absent pour un magasin ou une personne non connectée.
- Design system v2 : filets `#e6e0d8`, bouton 8 px, menu 12 px, actif bordeaux `#8D1D2C` en 700, focus 2 px bordeaux, pas de pilule.
- Une adresse inconnue = le portail grisé (« adresse inconnue »), jamais un lien vide.

## Review Focus
- `rec_api_url` / `mar_api_url` avec ou sans `/api` final, avec ou sans « / » : l'adresse rendue finit par « / ».
- Une adresse non http(s) ou non « /… » dans erp_cles : ignorée (grisé), jamais injectée dans un href.
- Re-rendu du cockpit pendant que le menu est ouvert : pas d'erreur, le menu se referme.
- Échap ferme le menu et ne ferme rien d'autre (fenêtres du cockpit, de Formation, de la fiche du CRM).
- Page de Formation sans garde chargée (`window.ACCES_PRET` absent) : le composant lit `/acces/moi` lui-même.

---

### Task 1: les adresses des portails (serveur du cockpit)
**Files:** Modify `shared/src/acces.php` · Create `shared/bin/tests_portails.php`
**Interfaces:** Produces `accesPortailsDe(?string $cockpit, string $rec, string $mar): array` (liste de
`['cle','nom','role','url'|null]`, dans l'ordre) et `accesPortails(): array` ; `/acces/moi` rend `portails` pour `role === 'siege'`.
- [ ] Test `tests_portails.php` : `accesPortailsDe('/consulant_bo/', 'https://h/crm/api', 'https://h/marketing/api/')` →
  urls `https://h/marketing/`, `https://h/crm/`, `/formation/`, `/consulant_bo/` ; `rec = 'javascript:x'` → url null ; `''` → null.
- [ ] `php shared/bin/tests_portails.php` échoue (fonction absente), puis implémentation, puis passe.
- [ ] Commit.

### Task 2: le composant (cockpit et Formation)
**Files:** Create `shared/public/assets/js/portails.js`, `shared/public/assets/css/portails.css` et leurs copies
`formation/public/formation/portails.js`, `portails.css` ; extend `shared/bin/tests_portails.php` (copies identiques).
**Interfaces:** `window.Portails.html(courant: string): string` (le bouton, à poser dans le rail) ;
`window.Portails.charger(api: string): Promise` (lit `ACCES_PRET` sinon `<api>/acces/moi`, puis remplit chaque `[data-portails]`).
- [ ] Test : les deux copies ont le même contenu.
- [ ] Implémentation, délégation au document (clic, clavier, clic dehors), rendu des lignes depuis `portails`.
- [ ] Vérification Playwright sur `/formation/` en local (mode ouvert) : ouvrir, ↓, Entrée, Échap.
- [ ] Commit.

### Task 3: les rails
**Files:** Modify `formation/public/formation/formation.js`, `index.html` ; `shared/public/assets/js/templates.js`,
`app.js`, `shared/public/index.html` ; `shared/public/connexion/connexion.js`.
- [ ] Formation : `Portails.html('formation')` à la place de « Retour au cockpit » (pas en mode incorporé).
- [ ] Cockpit : `Portails.html('pilotage')` sous l'en-tête du rail ; retirer `ext:formation/` des Applications (garder le catalogue).
- [ ] Connexion : « Portail Formation » sous le logo quand `?retour=` vise `/formation/`.
- [ ] Captures (Playwright) des deux rails, menu ouvert. `php shared/bin/test_chargement.php`, `tests_noms_globaux.php`.
- [ ] Commit.

### Task 4: registre
- [ ] `docs/PORTAILS.md` (les quatre portails de Sam, 12/12/2026), `formation/CLAUDE.md`. Commit.

### Task 5: le CRM (dépôt atelier-espace-candidat)
**Files:** `app/crm/api/index.php` (`portails` de `/settings`), `app/crm/web/src/Portails.tsx`, `Navigation.tsx`,
`styles.css`, `api.ts`, `App.tsx`, `CLAUDE.md`.
- [ ] `/settings` rend `portails` : marketing (`mar_api_url` sans `/api`), formation (origine du cockpit + `/formation/`),
  pilotage (`pil_api_url` sans `/api/cockpit`).
- [ ] `Portails` (même look, même clavier) en tête du rail, à la place de « Recrutement & Développement ».
- [ ] `npm run build` (tsc), capture du rail menu ouvert. Commit, push.
