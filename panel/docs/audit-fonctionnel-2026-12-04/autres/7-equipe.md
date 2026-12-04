# Part 7, Équipe, marketing, réglages : les points « Différent » et « Confort »

Compte rendu du 04/12/2026. Il couvre la section « À corriger » de `7-equipe-marketing-reglages.md` : « 2. Différent du
panel » (1 à 6) et « 3. Confort » (1 à 4).

Les captures sont faites au banc (127.0.0.1:8437, `deviceScaleFactor: 1`), avec le compte du magasin connecté. Les
lectures sur les vraies données sont des GET seulement.

| Point | Titre | État | Où / pourquoi | Captures |
|---|---|---|---|---|
| D1 | Profil : le `login` sort sous `identifiant` | **fait** (déjà) | `reglages_tfb.php:229` (`rglProfilDe`) : le `login` ne sort plus. Le test `tests_reglages.php:265` le vérifie. | — |
| D2 | Équipe : écritures avec le compte du cockpit | **fait** | Toutes les écritures passent par le compte du magasin seul, sans repli sur le cockpit. Les lectures restent cockpit puis admin. Voir le détail plus bas. | `7-equipe-planning-avant/apres.png`, `7-equipe-fiche-avant/apres.png` |
| D3 | Réductions par jour : minimum plafonné à 100 000 | **fait** | `boutique_tfb.php:239` : la borne du panel (9 999 999 999,99). `btqBonMagasin` n'est pas touché. | — (rien ne change à l'écran) |
| D4 | Prix d'un concurrent : produit, catégorie, unité, taille | **fait** | Formulaire : Ma catégorie, Mon produit, Unité, Taille, comme `items.twig:707-718`. Seuls les champs changés partent. Voir le détail plus bas. | `7-concurrents-prix-avant/apres.png` |
| D5 | Pas de relevé vide | **à décider** | Le lot 4 l'a écarté exprès (`concurrents_tfb.php:368` : « Un relevé vide n'est pas proposé »). L'ajouter est un choix de produit. | — |
| D6 | Demande au réseau : Office, txt et ZIP acceptés | **fait** | `assistance_tfb.php:71` (`AST_FICHIERS_RESEAU`) et `:217` : JPEG, PNG, GIF, WebP, PDF, MP4, comme `DemandService.php:23-24`. `assistance.js:37-38` filtre aussi. Les consultants gardent Office. | `7-assistance-reseau-avant/apres.png` |
| C1 | Journal : la valeur du taux horaire | **fait** | `equipe_fiche.php:206` : « taux horaire modifié », sans le montant. Le test `tests_equipe.php:671` le vérifie. | — (journal seulement) |
| C2 | Un fichier par envoi | **pas fait** | L'écran prend déjà plusieurs fichiers d'un coup (`multiple`, `assistance.js:116, 125`). Il les envoie l'un après l'autre (`:430`). Une seule requête porterait jusqu'à ~60 Mo de JSON. | — |
| C3 | Nom du PDF des redevances | **à décider** | Le nom de TF Buddy demande l'en-tête `Content-Disposition` de `dmOriginal` (`doc_magasin.php:400`), hors de ma liste. Le repli du panel (`royalty_invoice_{id}`) remplacerait un nom en français : c'est un choix. | — |
| C4 | Date d'un frais bornée à l'an prochain | **à décider** | Le rapport dit « rien à changer, sauf si des frais plus lointains sont voulus » (`frais.php:38`). | — |

## D2, le détail

- **Serveur** :
  - `equipe.php:259-294` : `eqpBonMagasin`, `eqpEcrire` (sur `tfaEcrireMagasin`), `eqpEcrit`, `eqpEchec`, `eqpArret` ;
  - le contrôle `tfaBonMagasin` avant chaque écriture : postes (`:462`), service (`:932`), retirer (`:1024`), créer la
    semaine (`:1166`), recopie et génération (`:1204`), fiche et notes (`equipe_fiche.php:194, 281`), absences
    (`equipe_absences.php:306, 383`) ;
  - une absence payée sans remplaçant ne touche pas TF Buddy : elle reste possible sans le compte du magasin
    (`equipe_absences.php:305`) ;
  - une série (recopie, retrait, absence) s'arrête au premier refus de droits ou à la première écriture sans réponse.
    Rien n'est rejoué. Une réussite partielle porte `incertain`.
- **Écran** (`equipe.js:85-90`) : sans compte du magasin, le message dit pourquoi, avec un lien « Connecter le compte
  TF Buddy du magasin » (`DashTfb.ouvrir`, `:2114`). Sans réponse : « Issue incertaine : … Relisez le planning ».
- **Suppressions** : un DELETE part maintenant avec le corps `[]`, comme dans `preparation_tfb`.

## D4, le détail

- **Serveur** (`concurrents_tfb.php`) :
  - `:104` : les unités du panel (pièce, portion, kg, litre, autre) ;
  - `:130` (`cnqProduits`) : les produits en vente et leurs catégories (`/shops/{s}/products/available`) ;
  - `:264-297` (`wr_concurrents_element`) : chaque champ est contrôlé ; une catégorie ou un produit inconnu, ou un
    produit d'une autre catégorie, donne 422. Liste illisible : 502.
- **Écran** : `concurrents.js:60, 143-147, 244` et `concurrents.css:42`. Sans liste lisible, les deux choix sont grisés.

## Vérifié

- **Le code du panel** (`/home/user/TFB-Panel`) :
  - `items.twig` pour les champs d'un prix ;
  - `DemandService.php` pour les formats du réseau ;
  - `RoyaltyController.php` pour le nom du PDF.
- **Les vraies données** (GET, cockpit en ligne, magasin 3) :
  - relevé 140 : quatre prix ;
  - unité `piece` et taille entière, des valeurs que la liste d'unités reconnaît.
- **Le profil en ligne** : il demande le compte du magasin (403). D1 n'a donc été vérifié que dans le code et le test.

## Non vérifié

- **Les écritures du compte du magasin chez TF Buddy** : `/schedule`, `/employees`, `/workstations`. Elles ne sont
  vérifiées qu'au banc.
- **Le DELETE avec le corps `[]`**.
- **Le PATCH d'un prix de concurrent** : je n'ai pas vérifié s'il est partiel ni s'il accepte `null` (taille effacée).
- **Le vrai PDF des redevances**.

## Banc et tests

- **Simulateurs** :
  - `banc/personnel_sim.php` : `POST /schedule`, `PATCH|DELETE /schedule/{id}`, `PUT /employees/{id}/workstations`, au
    compte du magasin seul. La fiche applique ses champs.
  - `banc/concurrents_sim.php` : le PATCH d'un prix applique catégorie, produit, unité et taille.
- **Tests** :
  - `tests_equipe` : 300 ok, 0 KO. Couvre sans jeton, avec le jeton d'un autre magasin, le refus 403 et 422, l'issue
    incertaine, la recopie arrêtée et aucun repli sur l'admin.
  - `tests_boutique` 122 / 0, `tests_concurrents` 81 / 0, `tests_assistance` 136 / 0.
  - `tests_reglages` 129 / 0, `tests_redevances` 44 / 0, `tests_frais` 58 / 0, `tests_personnel` 100 / 0,
    `tests_campagnes` 74 / 0.
  - `tests_equipe_chiffre` 29 / 0, `tests_primes` 305 / 0, `tests_planning_moi` 37 / 0, `tests_pointages` 25 / 0,
    `tests_employes_relus` 15 / 0, `tests_documents` 67 / 0, `consultant/bin/tests_suivi.php` 150 / 0.
  - `tests_noms_globaux` et `test_chargement` passent. `node --check` passe sur `equipe.js`, `concurrents.js` et
    `assistance.js`.
