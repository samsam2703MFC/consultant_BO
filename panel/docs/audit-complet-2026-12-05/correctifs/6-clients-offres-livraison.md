# Correctifs de l'audit complet — part 6 : Clients, Offres, Livraison (et le questionnaire /bureau)

05/12/2026 · part 6 · **26 faits, 0 pas fait, 2 à décider** — bugs : 4 majeurs et 8 mineurs faits ; design : 8 faits
(D2 l'était déjà) ; améliorations : 6 faites, 2 à décider (A5, A8).

Tout est essayé au banc (TF Buddy simulé, données fictives) : `banc.php` sur 8760 (sans base), 8960 (base de TEST
`cockpit_test_p6`), 8961 (`BANC_ACCES=panel` : le compte consultant lit `/panel/…`, comme en réel), site assemblé sur 8860.
Captures à `deviceScaleFactor: 2`, toute requête hors 127.0.0.1 refusée. Aucune écriture dans le vrai TF Buddy.

| Point | État | Ce qui change | Fichiers | Preuve |
|---|---|---|---|---|
| B1 (majeur) | fait | « Passer en entreprise » : le différé et la remise partent par `PATCH /panel/shops/{s}/b2b/clients/{id}`, avec le compte du magasin seul (`tfaBonMagasin` puis `tfaEcrireMagasin`), et seulement s'ils changent ; une remise hors 0-100 est refusée (422), plus ramenée à 100 ; plus de délai (décision 07) ; sans réponse : 504 « incertain », jamais rejoué. | `panel/src/clients_panel.php`, `panel/public/dashboard/clients.js` | `tests_clients_reprise.php` (5 vérifications B1), `tests_clients.php` (2) ; [avant](6-B1-passer-entreprise-avant.png) / [après](6-B1-passer-entreprise-apres.png), [remise 120 avant](6-B1-remise-120-avant.png) / [après](6-B1-remise-120-apres.png) ; corps au banc ci-dessous |
| B2 (majeur) | fait | Valider une demande de bureau lit le nom, la TVA, la tournée et le statut AVANT le rendu ; la saisie est gardée pendant l'envoi. | `clients.js` | corps reçu au banc ci-dessous ; `tests_clients_reprise.php` (lecture du code) |
| B3 (majeur) | fait | La recherche des clients des bureaux ne redessine que sur la frappe (plus sur le `change` de la sortie) : la frappe et le focus restent. | `panel/public/dashboard/livraison.js` | « mar » tapé : avant `m`, focus perdu, erreur `innerHTML … blur` ; après `mar`, focus gardé, aucune erreur ; [avant](6-B3-recherche-clients-bureaux-avant.png) / [après](6-B3-recherche-clients-bureaux-apres.png) ; `tests_livraison.php` |
| B4 (majeur) | fait | Le bloc VIES suit la frappe du numéro, plus sa sortie : le premier clic sur « Vérifier la TVA » passe. | `livraison.js` | un clic : avant « Vérifier la TVA (VIES) » (clic perdu), après « TVA valide : … » ; [avant](6-B4-verifier-tva-avant.png) / [après](6-B4-verifier-tva-apres.png) ; `tests_livraison.php` |
| B5 (mineur) | fait | Le résumé des Entreprises B2B dit le compte qui a lu la liste (`d.compte`) : « lues avec le compte consultant » quand c'est lui. La lecture reste permise au compte du cockpit (la règle vise les écritures). | `clients.js` | banc 8961, sans compte du magasin : [avant](6-B5-compte-liste-b2b-avant.png) « du magasin » / [après](6-B5-compte-liste-b2b-apres.png) « consultant » ; `tests_clients_reprise.php` |
| B6 (mineur) | fait | Retirer le client d'une offre est refusé, à l'écran (« Le client d'une offre ne se retire pas : choisissez-en un autre. ») et au serveur (422), comme au panel (client grisé à la modification) ; plus de « Offre enregistrée » trompeur. | `panel/public/dashboard/offres.js`, `panel/src/offres_client.php` | [avant](6-B6-retirer-client-avant.png) / [après](6-B6-retirer-client-apres.png) ; avant : PATCH sans `id_client` envoyé ; après : rien d'envoyé ; `tests_clients_reprise.php` |
| B7 (mineur) | fait | Convertir une offre sans la liste des employés : 503 « la liste des employés ne se lit pas », rien ne part (l'employé n'était plus contrôlé). | `offres_client.php` | `tests_clients_reprise.php` (503, `convert-to-order` jamais appelé) |
| B8 (mineur) | fait | Une remise de ligne au-delà de 100 %, négative, ou en € au-delà du prix d'une pièce est refusée : texte sous la ligne, message à l'enregistrement, et 422 au serveur. | `offres.js`, `offres_client.php` | [avant](6-B8-remise-150-avant.png) (ligne à 0,00 €, offre créée avec `discount_value` 150) / [après](6-B8-remise-150-apres.png) (« de 0 à 100 % », rien d'envoyé) ; `tests_clients_reprise.php` (un test existant passe de 150 % à 100 %) |
| B9 (mineur) | fait | Le PDF (et toute lecture) d'une offre que TF Buddy ne connaît pas : 404 « cette offre n'existe plus dans TF Buddy ». | `offres_client.php` | HTTP ci-dessous ; `tests_clients_reprise.php` |
| B10 (mineur) | fait | Refuser une demande déjà traitée : 409 « cette demande est déjà traitée ». | `panel/src/bureaux_dev.php` | HTTP ci-dessous ; `tests_bureaux_dev.php` (2) |
| B11 (mineur) | fait | Valider sans réponse de TF Buddy : 504 « issue incertaine. Relisez les bureaux avant de recommencer », envoyé une fois, la demande reste à valider. | `bureaux_dev.php` | `tests_bureaux_dev.php` |
| B12 (mineur) | fait | Échap sur l'aperçu d'un document ferme l'aperçu seul ; le tiroir de la tournée reste (`doc.js`, partagé, non touché). | `livraison.js` | après Échap : avant `{apercu: false, tiroir: false}`, après `{apercu: false, tiroir: true}` ; [avant](6-B12-echap-apercu-avant.png) / [après](6-B12-echap-apercu-apres.png) ; `tests_livraison.php` |
| D1 | fait | L'état d'une offre (en cours, convertie, archivée) par la couleur du texte, sans fond teinté. | `panel/public/dashboard/offres.css` | [avant](6-D1-etat-offres-avant.png) / [après](6-D1-etat-offres-apres.png) |
| D2 | fait (déjà) | La bande de la carte « Marge de l'offre » était déjà retirée (commit a81562ff3 du 04/12) : bord `1px solid rgb(230, 224, 216)` mesuré. | — | [avant](6-D2-marge-offre-avant.png) / [après](6-D2-marge-offre-apres.png) (identiques) |
| D3 | fait | Plus de `chip` ni de `tag-warn` dans Clients et Bureaux : « En ligne », « Pas de compte », « nom incomplet », statut d'un bureau, « Créé / Refusé / À valider », « à reprendre », « client TF Buddy n° … », compte webshop, « adresse à donner » se disent par la couleur du texte (`.pcl-et-ok`, `-att`, `-off`). | `clients.js`, `panel/public/dashboard/clients.css` | [particuliers](6-D3-badges-particuliers-avant.png) / [après](6-D3-badges-particuliers-apres.png), [bureaux](6-D3-statuts-bureaux-avant.png) / [après](6-D3-statuts-bureaux-apres.png), [demandes](6-D3-etiquettes-demandes-avant.png) / [après](6-D3-etiquettes-demandes-apres.png), [traitées](6-D3-etiquettes-traitees-avant.png) / [après](6-D3-etiquettes-traitees-apres.png) |
| D4 | fait | Graisses 500 et 600 → 400 (horaires de l'assistant de tournée, arrêts, aperçu, titres `.pcl-sous h5`). | `clients.css` | mesuré : 500 → 400, 600 → 400 ; [horaires](6-D4-graisses-horaires-avant.png) / [après](6-D4-graisses-horaires-apres.png), [bureau](6-D4-graisses-bureau-avant.png) / [après](6-D4-graisses-bureau-apres.png) |
| D5 | fait | Plus de `<b>` pour faire ressortir : la remise et le différé de la fiche, « Aucune tournée publiée. », les résumés `.ml-res`. | `clients.js`, `livraison.js` | [fiche](6-D5-fiche-particulier-avant.png) / [après](6-D5-fiche-particulier-apres.png), [tournées](6-D5-resume-tournees-avant.png) / [après](6-D5-resume-tournees-apres.png), [clients des bureaux](6-D5-resume-clients-bureaux-avant.png) / [après](6-D5-resume-clients-bureaux-apres.png) |
| D6 | fait | Les services du questionnaire : rayon 8 px, plus de pilule (999 px). | `panel/public/bureau/bureau.css` | [avant](6-D6-puces-questionnaire-avant.png) / [après](6-D6-puces-questionnaire-apres.png) |
| D7 | fait | Au téléphone (≤ 700 px) : un point de « À corriger » passe à la ligne dans la carte ; les segments gardent « 1–5 » sur une ligne et défilent au besoin. | `clients.css` | page à 461 px de large → 390 px ; [avant](6-D7-entreprises-telephone-avant.png) / [après](6-D7-entreprises-telephone-apres.png) (barre du bas hors cadre) |
| D8 | fait | Les filtres des demandes hors zone au téléphone : un segment qui défile (534 px → 316 px dans l'écran). | `clients.css` | [avant](6-D8-filtres-hors-zone-avant.png) / [après](6-D8-filtres-hors-zone-apres.png) |
| A1 | fait | Valider une demande : le bureau, son membre et le contact de facturation s'écrivent avec le compte du magasin seul (`tfaBonMagasin` avant toute écriture, puis `tfaEcrireMagasin`) ; l'écran demande le compte du magasin connecté. | `bureaux_dev.php`, `clients.js` | `tests_bureaux_dev.php` (sans compte : 403 sans appel ; autre magasin : 403 ; avec : `magasin POST …/offices/onboard`, `…/members`) ; banc 8960 : validation passée avec le compte du magasin |
| A2 | fait | « Créer le bureau » (hors zone) grisé sans le compte du magasin connecté, même quand le compte du cockpit lit les bureaux. | `clients.js` | banc 8961 sans compte : avant actif, après grisé ; [avant](6-A2-creer-sans-compte-avant.png) / [après](6-A2-creer-sans-compte-apres.png) |
| A3 | fait | Nettoyer la base : un avant qui ne se note pas est compté et dit (« N ne pourront pas être annulées ») ; annuler un lot dont rien n'a été noté : 409 « ce nettoyage ne peut pas être annulé », plus « 0 fiche remise comme avant ». | `panel/src/clients_nettoyage.php`, `clients.js` | `tests_clients.php` (2) |
| A4 | fait | Les boutons de choix du questionnaire (langue, qui paie, jours, remise, services) portent `aria-pressed`. | `panel/public/bureau/bureau.js` | mesuré : `["true","false","true"]` ; `tests_clients_reprise.php` |
| A5 | à décider | Aucune tournée publiée pour Gosselies en réel : ce n'est pas du code. | — | voir « À décider » |
| A6 | fait | Ouvrir une fenêtre de Livraison efface le message de la page. | `livraison.js` | [avant](6-A6-message-fenetre-avant.png) (succès + erreur) / [après](6-A6-message-fenetre-apres.png) ; `tests_livraison.php` |
| A7 | fait | Banc : `ErpApi::ecrire` répond 404 à une route inconnue ; le banc connaît désormais la conversion d'une offre (`POST /offers/{id}/convert-to-order`, l'offre passe à convertie) et les codes de bon ; l'équipe du magasin (`invOperateurs`) y est doublée, comme `offres_sim.php` la donne. | `panel/docs/maquettes/clients-panel/banc/banc.php`, `offres_sim.php` | extrait ci-dessous |
| A8 | à décider | Banc : garder toutes les écritures des clients et des offres. | — | voir « À décider » |

### Extraits (serveur, banc)

- **B1**, client fictif 1003, différé coché, délai 30, remise 120 puis 10 :
  - avant : un seul `PATCH /clients/1003` `{… "can_deferral":1, "payment_terms":30, "personal_discount_percent":100}` — la
    remise 120 ramenée à 100 en silence, et la fiche affiche « remise 100 % ».
  - après (120) : 422 « remise personnelle : un pourcentage de 0 à 100 », rien n'est envoyé.
  - après (10) : `PATCH /clients/1003` `{"is_b2b":1, … }` (sans conditions ni délai), puis
    `PATCH /panel/shops/3/b2b/clients/1003` `{"can_deferral":1, "personal_discount_percent":10}`, avec le compte du magasin.
- **B2**, « Bureau renommé » saisi, tournée 2 choisie :
  - avant : `{"nom":"Exemple avant", "route_id":"", …}` (les valeurs d'origine) ;
  - après : `{"nom":"Bureau renommé", "route_id":"2", …}`.
- **B9** `GET /exploitation/offres-client/pdf?shop=3&id=999` : avant `502 {"error":"L’ERP refuse la lecture de l’offre n° 999 (HTTP 404)."}` ;
  après `404 {"error":"cette offre n’existe plus dans TF Buddy"}`.
- **B10** `POST /dashboard/bureaux-dev/refuser` sur une demande « créé » : avant `200 {"ok":true}` (et la demande passait à
  « refusé ») ; après `409 {"error":"cette demande est déjà traitée"}`.
- **A7** `ErpApi::ecrire('POST', '/nimporte/quoi')` au banc : avant `200 {"id":5}` ; après
  `404 {"description":"banc : route inconnue (POST /nimporte/quoi)"}`.

## À décider

- **A5 · Aucune tournée publiée pour Gosselies (réel).** Ce n'est pas du code : `GET /dashboard/bureaux-dev/tournees?shop=3`
  rend 0 tournée, donc un bureau de la région ne peut que laisser une demande hors zone. Proposition : Sam (ou le magasin)
  publie les tournées de Gosselies dans TF Buddy.
- **A8 · Banc : garder toutes les écritures des clients et des offres.** Outil de test seulement, effort moyen, et
  `banc.php`, `clients_sim.php`, `offres_sim.php` servent aux neuf parts : les changer en même temps qu'elles fait des
  conflits de fusion. Proposition : une passe sur le banc après la fusion (un client créé relu dans la liste, le client
  d'une offre qui suit `id_client`, un journal d'écritures en liste au lieu de la dernière seule).
- **Remarque (A1, à trancher avec la règle des écritures).** À la validation, si la demande n'a pas encore sa société, celle-ci
  se crée par `bdvSociete` (`POST /shops/{s}/clients`), qui passe encore par `pclTf` (le consultant d'abord) : la fonction sert
  aussi au questionnaire public, où aucun compte du magasin n'existe, et « Ajouter un client » fait de même. Le compte du
  magasin est désormais exigé avant (rien ne part sans lui). Proposition : un paramètre « compte du magasin seul » pour
  `bdvSociete` à la validation, une fois vérifié que TF Buddy accepte `POST /shops/{s}/clients` avec ce compte.

## À dire à TF Buddy / au Marketing

- Rien de nouveau pour TF Buddy. À Sam : A5 (publier les tournées de Gosselies).

## Textes à mettre à jour

- `docs/DESIGN_SYSTEM.md` §7.9 et le tableau des états (« pastille fond `--chip` ») : Clients, Bureaux et Offres n'utilisent
  plus `.chip` ni `.tag-warn` pour un état ; l'état s'y dit par la couleur du texte (`.pcl-et-ok` vert, `.pcl-et-att` or,
  `.pcl-et-off` gris ; `.of-etat` dans Offres). À aligner sur la règle de Sam (pas de badge).
- `panel/CLAUDE.md` (si une ligne y décrit « Passer en entreprise ») : le différé et la remise partent par la route du panel
  avec le compte du magasin seul ; le délai ne s'écrit plus d'ici (décision 07).
