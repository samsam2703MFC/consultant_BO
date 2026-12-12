# Sélecteur des quatre portails — Formation sorti en portail à part (12/12/2026)

## Intention
Sam : « sors le module Formation en portail à part » ; « on le laisse dans le repo mais avec un front-end à part » ;
« on a donc Marketing · Recrutement · Formation · Pilotage » ; « siège seulement, avec une drop list stylée design avec
les 4 portails ». Le code de Formation est déjà séparé (`formation/`, tables `for_`, page `/formation/` avec son rail) :
ce qui manque, c'est qu'on le VOIE comme un des quatre portails, et qu'on passe d'un portail à l'autre d'un geste.

## Objectifs
- Une liste déroulante des quatre portails en tête du rail : Formation (`/formation/`), Pilotage (le cockpit) et
  Recrutement (le CRM, dépôt atelier-espace-candidat). Le portail ouvert est coché, en bordeaux.
- Elle remplace « Retour au cockpit » (Formation) et l'entrée « Formation ↗ » du groupe Applications (cockpit).
- La page de connexion dit « Portail Formation » quand on y arrive depuis `/formation/` ; après la connexion, on
  revient sur Formation (c'est déjà la règle de `?retour=`).
- Le registre (`docs/PORTAILS.md`) dit les quatre portails de Sam.

## Non-objectifs
- Rien ne bouge côté serveur de Formation : API sous `/formation/api/cockpit`, tables, mise en ligne, adresse.
- Accès : siège seulement (inchangé : `data-siege="1"`). Pas de compte formateur ni franchisé.
- L'application Marketing (`marketing/app/`, React, livraison à part) : pas dans ce lot.

## Approches
1. **Les adresses rendues par `/acces/moi` (retenue)** : la garde lit déjà `/acces/moi` sur chaque page ; pour une
   session du siège il rend `portails` (clé, nom, adresse). Le composant les lit, sans appel de plus.
2. Adresses écrites dans chaque page : simple, mais une adresse change d'un serveur à l'autre (banc, production).
3. Une route à part `/portails` : un appel de plus pour la même chose.

## Ce qui est décidé
- **Adresses** (`accesPortails()`, `shared/src/acces.php`) : Pilotage = `accesCockpit()` ; Formation = `/formation/` ;
  Recrutement = `rec_api_url` d'`erp_cles` sans `/api` ; Marketing = `mar_api_url` (sinon `marketingApi` de la
  configuration) sans `/api`. Une adresse inconnue : le portail est montré grisé (« adresse inconnue »).
  Seulement pour le siège (un magasin n'a pas de portail à choisir).
- **Composant** `portails.js` + `portails.css` (vanilla, sans dépendance) : `Portails.html(courant)` rend le bouton ;
  les clics, le clavier (Entrée, Espace, ↑ ↓, Échap) et la fermeture au clic dehors sont délégués au document, ce qui
  survit aux re-rendus du cockpit. Il lit `window.ACCES_PRET`, sinon appelle lui-même `<api>/acces/moi`.
  Deux copies identiques (Formation sert ses fichiers depuis son dossier) : `formation/public/formation/` et
  `shared/public/assets/` ; `shared/bin/tests_portails.php` vérifie qu'elles sont identiques.
- **Look** (design system v2) : bouton blanc à filet `#e6e0d8`, coins 8 px, nom du portail en 400 et chevron, filet qui
  fonce au survol ; menu = carte blanche à filet, coins 12 px ; chaque portail sur une ligne : point de 8 px, nom,
  rôle en `--muted` ; l'actif teinté de bordeaux en 700 avec ✓ ; focus bordeaux 2 px ; aucune pilule.
- **Recrutement** (dépôt atelier-espace-candidat) : le même menu en tête du rail du CRM, adresses rendues par
  `GET /settings` (`portails`).

## Laissé au constructeur
Les libellés courts de chaque portail, l'ordre (Marketing · Recrutement · Formation · Pilotage), le placement exact
dans chaque rail.
