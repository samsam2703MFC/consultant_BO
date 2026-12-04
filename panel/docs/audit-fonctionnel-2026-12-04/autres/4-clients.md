# Part 4 — Clients, bureaux, offres : « Différent » et « Confort »

Le rapport : `../4-clients-bureaux-offres.md`, « À corriger », points 2 à 9. `cp` = `panel/src/clients_panel.php`,
`cj` = `panel/public/dashboard/clients.js`, `oc` = `panel/src/offres_client.php`. Captures au banc (données fictives).
La maquette avant le code n'a pas été demandée ici : les captures montrent ce qui est fait.

| # | Point | État | Où, ou pourquoi | Capture |
|---|---|---|---|---|
| 2 | Le temps de l'Analyse B2B sans le compte du magasin | **fait** | `cp:66` (8 s), `cp:600-637` (`pclTf`, paramètre `$delaiCockpit`). Le consultant attend 8 s au plus. L'admin n'est plus essayé après un consultant sans réponse. Seules les lectures `/panel/` de Clients le demandent (`cp:476-477`, `820`, `888`, `918`). Les autres modules (`tfaAppel`) gardent 25 s. Réel : 45 s par mois, puis environ 8 s. | `4-analyse-sans-reponse-avant.png` / `-apres.png` |
| 3 | Le message d'échec de l'Analyse B2B | **fait** | `cp:659-666` (`pclRefusDit`). Avec un code 0 sans refus, le texte devient « TF Buddy ne répond pas pour … : réessayez dans un moment. » Un vrai refus garde son texte. | même capture |
| 4 | « À compléter » et Peppol : la liste et la fiche | **fait** | `cp:168-183` (`pclManques`) : un identifiant absent ne manque plus. Un identifiant mal écrit est à corriger (`peppol_forme`, la clé de Factures). `cp:70` : version 4 de la liste gardée. `cp:822-835` : la liste du panel ne porte pas l'identifiant, elle prend « mal écrit » dans la liste de base. `cj:51`, `cj:606-608` : la fiche dit « aucun · Peppol par la TVA » en gris, ou « mal écrit » en bordeaux. `cj:1659` : l'aide de « Passer en entreprise ». `panel/CLAUDE.md:355-357`, la seule phrase. Réel : 1 identifiant sur 4 mal écrit aux magasins 2 et 3. | `4-peppol-fiche-avant.png` / `-apres.png` |
| 5 | Les conditions d'une entreprise : la route | **fait** (différé, remise) · **à décider** (délai) | `cp:1216-1249`. Le différé et la remise d'une entreprise partent par `PATCH /panel/shops/{s}/b2b/clients/{id}`, avec `tfaBonMagasin` avant toute écriture, puis `tfaEcrireMagasin`. Sans réponse : 504 « incertain », jamais rejouée. Le refus passe par `tfaEchecMagasin`. Les coordonnées passent d'abord par `/clients/{id}` ; si la seconde écriture échoue, le message dit que le reste est enregistré. Sources : la spécification (`ClientGlobalUpdateInput` « rejects … shop-commercial fields », prod et test) et le panel (`B2BClientRepository.php:177-179`, `index.twig:2114-2136`). **Le délai (`payment_terms`)** : ni la spécification ni le panel ne montrent une route qui l'accepte. Il reste sur `/clients/{id}`. Le particulier n'a pas changé : le rapport le dit « pareil ». | serveur seul, pas de capture |
| 6 | L'éditeur du bureau | **fait** | `cj:1173-1182` : le contact est l'actif de rôle « contact » ; sinon, le responsable noté sur le bureau. La TVA, le nom et l'e-mail du contact sont attendus. Le contact part toujours. `cj:1087-1090` : les champs portent `*`. Le serveur contrôle aussi (`cp:1112-1125`). | `4-bureau-editeur-avant.png` / `-apres.png` |
| 7 | Les contacts d'un bureau | **fait** | `cj:970` : `requis: true` sur l'e-mail. `cp:1175-1177` : l'e-mail est refusé vide à l'ajout, ou vidé à la modification. | `4-bureau-contact-avant.png` / `-apres.png` |
| 8 | Le corps de l'offre | **fait** (création) · **à décider** (modification) | `oc:250-261` : à la création, un retrait envoie `null` pour l'adresse et les frais (`OfferService::insert`). `oc:278-284` : chaque ligne porte `id_discount_type`, `discount_value` (0,00 sans remise) et `discount_amount`. **À décider** : `null` sur un PATCH, que TF Buddy ne permet pas d'essayer. La modification garde `''` et 0. | serveur seul, pas de capture |
| 9 | Le résumé envoyé par l'assistant « Ajouter un bureau » | **fait** | `cj:1270-1277` : la case est décochée par défaut, comme au panel (`offices-onboarding.js:39`) et comme `bureaux_dev.php:884`. Un e-mail ne part qu'après un choix. | `4-bureau-resume-avant.png` / `-apres.png` |
| + | En plus : le type de remise 0 lu comme un % | **fait** | `oc:83-92` (`ocTypeRemise`). TF Buddy rend 0 pour une remise en € (réel, magasin 4, offre 70 : 50 × 2,50 € remisés de 0,50 € → 25 €). Le dashboard la lisait en % : à l'écran « 0,5 % », et 0,63 € réécrit au prochain « Enregistrer ». 0 et 2 sont maintenant des € ; 1 reste %. | serveur seul (le texte d'Offres suit) |

## Vérifié
- Les tests : `panel/bin/tests_clients_reprise.php` donne 81 OK, dont 18 nouveaux (2 à 8 et le type 0). `tests_clients` : 133.
  `tests_clients_lot4` : 23. `tests_bureaux_dev` : 62. Tous les autres `panel/bin/tests_*.php` passent, ainsi que
  `pilotage-reseau/tests/hr/run.php`, `tests_noms_globaux`, `test_chargement` et `node --check` sur `clients.js`.
- Au banc (127.0.0.1) :
  - le différé et la remise partent sur la route du panel, le délai et le téléphone sur `/clients/{id}` ;
  - sans compte du magasin, l'écriture est refusée ;
  - une offre en retrait se crée avec des `null`, et sa ligne sans remise porte type 1, valeur 0 et montant 0.
- Le banc (`clients_sim.php`) :
  - il note `PATCH /panel/shops/3/b2b/clients/{id}` ;
  - le fichier `banc-b2b-muet` du dossier temporaire rend le tableau de bord B2B muet pour les comptes du cockpit.

## Pas vérifié
- L'écriture réelle par la route du panel, avec le compte du magasin : elle est interdite ici. La spécification ne
  décrit pas son corps (« not inferred »), mais le panel l'utilise.
- Le délai de l'admin (20 s, fixé dans `shared/src/erp_api.php`) : il n'est plus attendu, mais il n'a pas été raccourci.
- Une entreprise au Peppol mal écrit, au banc : sa fiche vient du simulateur de Factures, qui n'est pas dans mes fichiers.
  Ce cas est couvert par les tests.
