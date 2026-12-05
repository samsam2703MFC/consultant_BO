# Correctifs, part 7 : Achats

05/12/2026 · part 7 (Commandes fournisseurs, Reçues, Stock et inventaires, Réclamations, Matières) · **30 faits, 1 pas fait, 1 à décider** (16 bugs sur 16, 9 écarts de design sur 9, 4 améliorations sur 6).

Rapport d'audit : [`../7-achats.md`](../7-achats.md). Captures au banc (TF Buddy simulé, données fictives), `deviceScaleFactor: 2`, avant sur le code d'origine,
après sur le code corrigé : `7-<point>-<sujet>-avant.png` / `-apres.png` dans ce dossier.

| Point | État | Ce qui change | Fichiers | Preuve |
|---|---|---|---|---|
| B1 · bloquant | fait | Le montant d'une réclamation se calcule au prix d'achat de son magasin : une lecture `/shops/{s}/materials` par magasin présent, de front ; sans prix lisible pour ce magasin, pas de montant (jamais le prix d'un autre). | `panel/src/reclamations_magasin.php` | `tests_reclamation_refs.php` : avant `{"1":2.4,"2":2.4}` (le prix du magasin 2 pour les deux), après 2 × 1,20 = 2,40 € (magasin 2) et 2 × 1,50 = 3,00 € (magasin 5) |
| B2 · bloquant | fait | Reçues : la colonne s'appelle « Valeur HT », la valeur dit « estimée » (celle de la commande, seule rendue par la liste de TF Buddy) ou « reçue » dès que la livraison est lue (détail ouvert). | `achats.js` | `7-B2-valeur-recue-*.png` ; au banc, SLF-2026-1188 : « 469,40 € estimée », détail ouvert « 456,80 € reçue » |
| B3 · bloquant | fait | Une session de magasin : `shop` obligatoire (400 « magasin attendu ») et le sien (403 « acces ») pour `/fournisseurs/reclamations` et `/fournisseurs/reclamation/refs`, dans le gestionnaire (`rcRefusSession`, sur le modèle de `profilEquipeRefus`). Siège et mode ouvert : inchangés. La synthèse du réseau (suivi consultant) appelle la fonction sans la garde de la route. `shared/src/acces.php` non touché. | `panel/src/reclamations_magasin.php`, `consultant/src/franchises.php` | `tests_reclamation_refs.php` : avant, la session du magasin 5 sans `shop` recevait les lignes des magasins 2 et 5 ; après, 400 `{"error":"magasin attendu"}`, 403 `{"error":"acces"}` pour le magasin 2, ses lignes seules avec `shop=5` |
| B4 · majeur | fait | Livré, prix, colis et compté : au « change », la vue est recalculée hors du document puis reprise en place (textes, attributs, valeurs, nœuds qui changent) ; le champ cliqué ensuite reste le même nœud, la saisie suivante tient. | `achats.js` | `7-B4-saisie-perdue-*.png` ; Inventaire (bureau et téléphone) : avant `2, —, 4`, après `2, 3, 4` ; livré et colis inchangés (`1, 2, 3` ; `5, 1, 7`), aucune erreur de page |
| B5 · majeur | fait | Nouveau fournisseur libre : « Chercher » et « Ajouter le fournisseur » s'activent en place, sans redessiner à la première lettre. | `achats.js` | `7-B5-tva-melangee-*.png` : avant « E0999999999B » / « echniT », après « BE0999999999 » / « Techni » |
| B6 · majeur (sécurité) | fait | `?sondeRecette=` et `mfSondeRecette()` retirés : plus aucun appel à `/recipes/{id}/flatten`. La recette aplatie se lit déjà par `/shops/{s}/recipes/{id}/cost` (`recette_produit.php`). Un test lit tout le code (PHP et JS de `panel`, `consultant`, `shared`, `marketing`, `formation`, `trooper`, `commercial`) et échoue si `flatten` y revient. | `panel/src/matiere_fiche.php`, `panel/bin/tests_achats.php` | `tests_achats.php` : avant `panel/src/matiere_fiche.php:336`, après 0 dans 444 fichiers |
| B7 · mineur | fait | « Recommencer la catégorie » vide aussi Hors stock (`invLignes`, les lignes du tableau). | `achats.js` | `7-B7-hors-stock-raz-*.png` : avant 1,2 reste, après champ vide et bouton grisé |
| B8 · mineur | fait | Réclamation : le SKU se trouve entier ou en partie, quelle que soit la casse (`rcNorm(m.sku).includes(q)`). | `dashboard.js` | `7-B8-sku-*.png` : « S11-213 », « s11 », « 213 » trouvent le lait |
| B9 · mineur | fait | Document d'une commande (demande, inventaire) inconnue du magasin : 404 « commande introuvable pour ce magasin » quand le compte du magasin a répondu 404 (`achRefusDocument`). | `panel/src/achats.php` | banc, `GET /dashboard/achats/document?type=commande&id=999` : avant `403 {"error":"HTTP 403 : SHOP_TOKEN_REQUIRED"}`, après `404 {"error":"commande introuvable pour ce magasin"}` |
| B10 · mineur | fait | Nouvelle commande : jours et ventes ramenés dans leurs bornes à chaque changement (0 → 1 jour, 0 % → 50 %, vide → la valeur d'avant) ; « 1 jour » au singulier. | `achats.js` | `7-B10-jours-zero-*.png` : avant « 0 » dans les champs et calcul à 7 jours / 100 %, après 1 et 50, « pour 1 jour … à 50 % » |
| B11 · mineur | fait | Minimum par jour vide : « Enregistrer » grisé (mis à jour en place à la frappe) ; 0 seulement tapé. | `achats.js` | `7-B11-minimum-vide-*.png` : avant actif (PATCH 0 envoyé), après grisé |
| B12 · mineur | fait | Réception : une date future (plus de 10 minutes après l'heure de Bruxelles) est refusée au serveur (422), rien ne part à TF Buddy. | `panel/src/achats.php` | `7-B12-date-future-*.png` ; banc : avant `POST /orders/501/delivery` avec `delivered_on 2027-01-15T10:00`, après 422 « la date de livraison est dans le futur : … », aucune écriture ; `tests_achats.php` |
| B13 · mineur | fait | Suivi chez le fournisseur : NEW, FINALIZED, CANCELLED en français ; les documents nommés (« Bon de livraison », « Facture pro forma », « Facture »), lus sous `type`/`number` comme sous `document_type`/`document_number` (les noms du panel TF Buddy). | `panel/src/achats.php`, `achats.js` | `7-B13-suivi-*.png` : avant « finalized », « DELIVERY_NOTE BL-2026-1203 » ; après « Finalisée », « Bon de livraison BL-2026-1203 » ; `tests_achats.php` |
| B14 · mineur | fait | PDF de la demande d'achat : « Ventes prévues 120 % ». | `panel/src/achats.php` | `7-B14-demande-pdf-*.png` ; `tests_achats.php` |
| B15 · mineur | fait | « Commander » une demande d'achat reprend sa période, son début et ses ventes. | `achats.js` | `7-B15-demande-commander-*.png` : demande 366, avant 7 jours dès le 05/12 à 100 %, après 14 jours dès le 04/12 à 120 % |
| B16 · mineur | fait | Réclamation : la valeur de la ligne au centime, comme le prix. | `dashboard.js` | `7-B16-valeur-centime-*.png` : avant « 1 × 1,05 € = 1 € », après « = 1,05 € » |
| D1 | fait | Matières, En stock : le chiffre à l'encre, l'état en mot coloré dessous (« sous le minimum », « à zéro », « négatif », « minimum à corriger »). | `achats.js`, `achats.css` | `7-D1-etat-stock-*.png` |
| D2 | fait | Couleurs en dur remplacées par les jetons : l'écart « en trop » à l'encre (plus de bleu), `.rc-aide` `--prize-ink`, `.rc-fait` encre et `--muted`, `.rc-scanmsg` `--table-head` / encre / `--green`. | `achats.css`, `dashboard.css` | `7-B4-saisie-perdue-*.png` (« + 2 » bleu puis encre), `7-D7-cartes-*.png` |
| D3 | fait | Coche, croix, plus, moins et clavier en icônes SVG linéaires (§8.4) : écarts nuls d'Achats, photo hors produit, toute la saisie d'une réclamation et le scanner. | `achats.js`, `achats.css`, `dashboard.js` | `7-D3-glyphes-*.png` (téléphone : plus d'emoji clavier) |
| D4 | fait | Motif choisi d'une réclamation : pastille de choix (liseré bordeaux) ; filtre actif en bordeaux plein (`.filter.is-on`). | `dashboard.css` | `7-D4-motif-choisi-*.png`, `7-D7-cartes-*.png` |
| D5 | fait | `.rc-st` en 400. | `dashboard.css` | `7-D7-cartes-*.png` |
| D6 | fait | Refus et erreur des réclamations en `--stop` (`.rep.ko`, `.rc-scanmsg.ko` sur `--stop-soft`), plus en bordeaux. | `dashboard.css` | extrait : `.rc-scanmsg.ko{background:var(--stop-soft);color:var(--stop)}` |
| D7 | fait | Cartes de réclamation : plus d'aplat bleu ou vert, l'attente et la réponse dites par la couleur du texte. | `dashboard.css` | `7-D7-cartes-*.png` |
| D8 | fait | Inventaire : l'aide prend la place libre et passe à la ligne elle-même, « Précédente / Suivante » restent sur la barre ; Matières : « Matière, n° ou SKU ». | `achats.js`, `achats.css` | `7-D8-barre-inventaire-*.png`, `7-D8-recherche-matieres-*.png` |
| D9 | fait | Suivi : « écart − 25,20 € » avec U+2212, comme les écarts de ligne. | `achats.js` | `7-D9-signe-moins-*.png` |
| A1 | fait | Échap ferme la fenêtre ouverte d'Achats (sauf pendant un envoi), où que soit le focus, comme commandes.js. | `achats.js` | banc : avant les deux fenêtres restent ouvertes (1, 1), après fermées (0, 0) ; `tests_achats.php` |
| A2 | à décider | — | — | voir plus bas |
| A3 | pas fait | Sans objet : la prémisse « 5 % » ne tient pas. `variationAvenir` est en % : `>= 0.05` veut dire 0,05 %, le seuil où `varPct` cesse d'écrire « inchangé » ; le lot arrondit au dixième (0,1 %) et compte `> 0`. Les deux comptent donc les mêmes hausses visibles ; rien à aligner. | — | lecture de `achVariation` et `achLot` (`panel/src/achats.php`) et de `varPct` (`achats.js`) |
| A4 | fait | Nouvelle commande : un début passé se dit sous le calcul (« Le début est passé : le calcul compte aussi des jours déjà écoulés »). | `achats.js` | `7-A4-debut-passe-*.png` |
| A5 | fait | Les documents du fournisseur s'enregistrent sous leur nom et numéro : `Bon-de-livraison_BL-2026-1203.pdf`, `Facture-pro-forma_PF-2026-0877.pdf` (le CMR garde `CMR_SLF-2026-1203.pdf`). | `panel/src/achats.php` | banc : avant `Document-fournisseur_SLF-2026-1203_9001.pdf` / `_9002.pdf` ; `tests_achats.php` |
| A6 | fait | Hors produit : le libellé du motif quand TF Buddy ne rend que son code. | `achats.js` | `7-A6-motif-hors-*.png` : avant « delivery_issue », après « Livraison (déchargement, emballage) » |

Tests : `php panel/bin/tests_achats.php` 215 ok (187 avant ; 28 ajoutés : B6, B9, A5, B12, B13, B14 au serveur, et la lecture du code
d'Achats et des réclamations pour B2, B4, B5, B7, B8, B10, B11, B13, B15, B16, A1, D2, D3, D4 à D7) ; `php panel/bin/tests_reclamation_refs.php`
40 (13 ajoutés : B1, B3 ; 9 échouent sur le code d'origine) ; `consultant/bin/tests_reclamations.php` 63, `tests_suivi.php` 150,
`tests_verification_correction.php` 184 ; `shared/bin/tests_noms_globaux.php` (aucun nom en double), `shared/bin/test_chargement.php`
(tout se charge), `pilotage-reseau/tests/hr/run.php` 141 ; `php -l` et `node --check` sur chaque fichier touché.

## À décider

- **A2 · un test d'écran pour la frappe.** Raison : il faut Playwright et un Chromium, qui ne sont ni dans le dépôt ni dans la CI ;
  c'est un nouvel outil à installer et à tenir. Proposition : un script `panel/bin/banc_frappe.cjs` lancé à la main au banc (taper puis
  cliquer : compté, colis, livré, TVA ; il reprend les gestes des captures de ce correctif), hors CI.

## À dire à TF Buddy

- La liste des commandes livrées ne porte que `approximate_value_net`, la valeur estimée à la commande. Une valeur livrée dans la liste
  (par exemple `delivered_value_net`) laisserait Reçues afficher la valeur reçue sans lire chaque livraison.
- Les documents du suivi chez le fournisseur : le panel TF Buddy lit `document_type` / `document_number`
  (`views/order/pending.view.php`), le cockpit et le banc lisaient `type` / `number`. Le cockpit lit maintenant les deux ; à confirmer
  avec TF Buddy, et le banc (`achats_sim.php`) à aligner sur les noms de l'API.

## Textes à mettre à jour

- Aucun `CLAUDE.md` ni `docs/DESIGN_SYSTEM.md` à changer. L'en-tête de `achats.css` (« .ach-bleu : en trop ») est mis à jour ici.

## Fichiers hors du périmètre de la part

- `panel/public/dashboard/dashboard.js` (réclamations : B8, B16, D3) et `panel/public/dashboard/dashboard.css` (`.rc-*` : D2, D4 à D7),
  partagés ; seules les lignes de ces points.
- `consultant/src/franchises.php` (une ligne : la synthèse du réseau appelle `ep_fournisseurs_reclamations(true)`, sans la garde de
  session de B3).
