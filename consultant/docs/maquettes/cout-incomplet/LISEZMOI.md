# Le coût incomplet de TF Buddy : du dashboard au cockpit (maquette, 18/12/2026)

Demande de Sam (18/12/2026) : « Le résumé du jour (TF Buddy) — take from dashboard franchisé, par contre retravailler
tout le manquant dans le cockpit de pilotage (recette, emballage, …) ».

Lecture : la carte du dashboard dit au magasin **pourquoi** le coût matière du jour est incomplet (recette pas
configurée, emballage invalide, matière sans valeur…), mais le magasin ne peut rien y faire (ce sont des réglages du
réseau). On retire ce « pourquoi » du dashboard et on le traite au cockpit, pour tout le réseau, avec de quoi corriger.

Validée le 18/12/2026 (« Fais avec reco » : l'onglet du cockpit, la variante A au dashboard) ; codée le même jour,
voir « Code » plus bas.

## Les fichiers

| Fichier | Ce que c'est |
|---|---|
| `avant-dashboard-resume-jour.png` | La carte aujourd'hui, Opérationnel du magasin (banc, données fictives ; le vrai `dashboard.js`) |
| `avant-cockpit-recettes.png` | Complétude ERP › Recettes à corriger aujourd'hui (le vrai cockpit, faux panel des tests) |
| `apres-1-cockpit-cout-incomplet.png` | **Après** : un troisième onglet « Coût incomplet · TF Buddy », trois groupes |
| `apres-2-cockpit-emballage.png` | **Après** : le tiroir d'un emballage (son contenu, son prix par magasin, poser le prix, ses produits) |
| `apres-3-dashboard-planche.png` | **Après**, côté magasin : variante A (la carte sans la partie coût) et B (la carte retirée) |
| `capturer-avant.cjs`, `capturer-dashboard.cjs`, `maquette.cjs`, `maquette.html`, `tiroir.html`, `planche-dashboard.html` | Les scripts et la maquette |

## Ce qui change

**Cockpit** — Complétude ERP › Recettes à corriger reçoit un troisième onglet, entre « Recettes à corriger » et
« Matières premières » : **Coût incomplet · TF Buddy**. Ce n'est plus le cockpit qui juge (les dix règles), c'est ce
que TF Buddy dit de chaque vente (`margin_status = COST_INCOMPLETE`, et la raison de `daily-summary › cost_details`).

- En tête : la part du CA dont TF Buddy connaît le coût, par magasin, sur 30 jours (couleur du texte, pas de badge).
- Des filtres par cause : Emballage, Recette, Matière sans prix, Portion / poids / supplément, Coût gardé à la vente.
- **Emballages** : une ligne par emballage, pas par produit (corriger l'emballage n° 8 corrige ses 5 produits) ;
  « Ouvrir l'emballage » → le tiroir : ses matières, leur prix dans chaque magasin, poser le prix qui manque (le prix
  de référence, écrit avec le compte du cockpit, comme `adapter_sous_recette.php` › `remplacer_prix`), ou « Changer
  l'emballage de ces produits » (Paramétrage produits, champ Emballage). Une recette qui contient un emballage
  (`PACKAGING_IN_RECIPE`, relevé en vrai sur Poke Poulet Classique et Choux farcis) : « Sortir de la recette ».
- **Recettes** : sans recette, formule, recette vide, matière sans prix : les gestes de « Recettes à corriger »
  (Rattacher une recette, Poser le prix…), repris tels quels.
- **Coût gardé à la vente** : la recette est complète aujourd'hui, mais les ventes ont été faites avant : rien à
  corriger, la ligne sort avec les jours.

**Dashboard du magasin** — A (recommandé) : la carte garde « Sur place · À emporter · Livraison » et les heures des
vendeurs, sans la ligne « Coût matière incomplet » ni « Pourquoi ». B : la carte est retirée entière.

## Les chiffres

Réels, lus par l'API de TF Buddy le 18/12/2026 (ventes du 18/11 au 17/12, `statistics/sales/product-category-groups`) :
120 090 € de ventes sans coût connu sur 389 083 € (30,9 %) ; Corbais 30,1 %, Gosselies 33,7 %, Halle 20,0 %, Sombreffe 38,8 %.

Les causes sont **déduites** dans la maquette : `daily-summary` rend 401 depuis une session cloud, seul le serveur du
cockpit le lit. Déduction : recette lue par `/shops/{s}/recipes/{id}/cost`, emballage par `id_package` de
`products/available`. Les produits dont la recette est complète et qui portent l'emballage n° 8 (32 988 €) ou n° 2
(19 294 €) pèsent à eux seuls 43 % du manque. Le détail « pas de prix à Gosselies et à Halle » et le contenu du tiroir
(Sachet cougnou kraft, Étiquette ronde) sont **fictifs** : `/packages/{id}` n'est pas lisible d'ici.

## Tranché

1. Dashboard : A (recommandé), codé.
2. Coût gardé à la vente : « rien à faire » (recommandé) ; la ligne sort avec les jours.

## Code (18/12/2026)

- Serveur : `consultant/src/cout_incomplet.php` (préfixe `cin`), routes `GET /verification/cout-incomplet` et
  `GET /verification/cout-incomplet/emballage?id=`, siège seul ; GET seulement, jamais `flatten`. Tests :
  `php consultant/bin/tests_cout_incomplet.php`.
- Écran : `consultant/public/assets/js/verification-cout-vals.js`, `verification-cout-tpl.js`, styles `cim-` de
  `shared/public/assets/css/verification.css`.
- Dashboard : `ep_caisse_resume_jour` (`panel/src/caisse.php`) ne lit plus `daily-summary` et ne rend plus `cout` ;
  `opResumeJour` (`dashboard.js`) garde les services et les vendeurs.

| Capture | Ce que c'est |
|---|---|
| `code-1-cockpit-cout-incomplet.png` | Le vrai écran, sur l'analyse réelle du 18/12/2026 (lue par le vrai module) |
| `code-2-cockpit-emballage.png` | Le tiroir de l'emballage n° 8 : son contenu est **FICTIF** (dit dans le tiroir) |

`node consultant/docs/maquettes/cout-incomplet/capturer-code.cjs <analyse.json> <dossier des fixtures>` : l'analyse
réelle n'est pas dans le dépôt (ventes par produit, dépôt public) ; elle se refait par le module sur l'API de TF Buddy.

Lectures du 18/12/2026 depuis une session cloud : ventes 200, `products/available` 200, `recipes/{id}/cost` 200 (98) ;
`daily-summary` et `packages/{id}/cost` 401. L'écran le dit (« cause déduite »). Le compte du cockpit en ligne les lit
peut-être : alors les causes viennent de TF Buddy et le tiroir montre le vrai contenu, sans rien changer au code.
Chiffres de la capture : 69,1 % du CA a un coût connu ; Emballage 61 375 €, Recette 32 094 €, Coût gardé 26 595 €.
