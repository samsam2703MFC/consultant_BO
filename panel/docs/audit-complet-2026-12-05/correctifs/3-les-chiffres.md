# Correctifs, part 3 : les chiffres

05/12/2026 · part 3 (Rapports, Trésorerie avec Frais et Redevances, Semaine, Mois, Année, Opérationnel, Analyse,
`/resultat-mobile`) · **fait 15 · fait en partie 1 (B1) · pas fait 0 · à décider 4**

Toutes les captures sont prises au banc, sur des données fictives (TF Buddy simulé, base `cockpit_test_p3`), à
`deviceScaleFactor` 2. Les captures « avant » viennent du code d'origine, les « après » de la branche `fix-p3`. Aucune
lecture ni écriture n'a été faite dans le vrai TF Buddy ou dans le cockpit en ligne.

| Point | État | Ce qui change | Fichiers | Preuve |
|---|---|---|---|---|
| B1 · CA différent selon l'écran (bloquant) | fait en partie | Opérationnel, Semaine, Mois et téléphone : chaque jour prend le CA du Z (`sales_before_corrections` du daily-summary, celui de Rapports › Jour et du PDF). margin-heatmap ne fournit plus que son taux de marge et les tickets. Un jour sans Z garde margin-heatmap, et `caSource` le dit. Année, la série des semaines et l'Analyse sont **à décider** (voir plus bas). | shared/src/resultat.php, shared/src/endpoints.php | tests_pnl_ht, section « le Z » (10 tests). Le banc ne sert pas `/exploitation/*`. |
| B2 · TVA du P&L hors TVA trop haute (bloquant) | fait | Les relevés neufs refont la TVA ticket par ticket : TTC × taux ÷ (100 + taux) (`vpTvaTicket`, marque `tv` 2). Les relevés gravés avant, la caisse et le taux habituel corrigent leur somme (`phPartTfb`). | consultant/src/ventes_pro.php, shared/src/pnl_ht.php | tests_pnl_ht, section B2 (19 tests) ; chiffres ci-dessous |
| B3 · « 1.234,56 » lu 1,23 € (bloquant) | fait | Les trois lectures (Modifier, Ajouter, plan) acceptent « 1.234,56 », « 1 234,56 » (espace, espace insécable, espace fine), « 1234,56 », « 1234.56 », et lisent « 1.234 » comme 1 234. Chacun garde son propre lecteur, sans fonction globale. | panel/public/dashboard/frais.js, dashboard.js (`frMontant`), tresorerie.js (`lireNombre`) | `3-B3-ajout-montant-avant/apres.png`, `3-B3-ligne-modifiee-avant/apres.png` ; tests_frais (13 cas joués par node), tests_tresorerie |
| B4 · pages de transfert jamais refaites dès 1 000 € (majeur) | fait | `RTR_NB` accepte l'espace, l'espace insécable, l'espace fine et la virgule comme séparateurs de milliers. `rtrCentimes` les retire. | panel/src/rapport_transferts.php | tests_rapport_transferts (42 ok) ; avant et après ci-dessous |
| B5 · ajouter et annuler un frais avec le compte du cockpit (bloquant) | fait | Les deux écritures passent par `tfaBonMagasin` puis `tfaEcrireMagasin` / `tfaMagasin`, avec le compte du magasin seul. Le jeton d'un autre magasin est refusé avant tout envoi. Une écriture sans réponse n'est pas renvoyée : « issue incertaine, relisez ». À l'écran, « Ajouter au panel » reste grisé sans le compte, avec « Connecter le compte du magasin ». | panel/src/frais.php, panel/public/dashboard/dashboard.js, frais.css | `3-B5-ajout-sans-compte-avant/apres.png` ; HTTP ci-dessous ; tests_frais et tests_pnl_ht |
| B6 · « aujourd'hui » en UTC (mineur) | fait | Le dashboard (date par défaut, `AUJ`, et donc le mois des Frais) et le « dans N jours » des Redevances suivent l'heure de Bruxelles (Intl). | panel/public/dashboard/dashboard.js, redevances.js | `3-B6-frais-minuit-*` (01/12 à 0 h 30 : novembre → décembre), `3-B6-redevances-minuit-*` (« dans 11 jours » → « dans 10 jours ») ; tests_rapports, tests_redevances (horloge forcée, hiver et été) |
| B7 · jour ou mois futur tapé (mineur) | fait | Le champ reprend la valeur affichée et un message s'affiche : « Pas de rapport pour un jour futur : le jour montré reste le mardi 1 décembre 2026. » (le même pour un mois). La page n'est pas redessinée. | panel/public/dashboard/rapports.js | `3-B7-jour-futur-avant/apres.png` ; tests_rapports |
| B8 · « Redevances de octobre » (mineur) | fait | « Redevances d'octobre », « d'août », « d'avril ». | panel/public/dashboard/redevances.js | `3-B8-redevances-titre-*` ; tests_redevances (node) |
| B9 · valorisation TTC × marge HT (mineur) | fait | La TVA « TTC × taux » du résumé mensuel est corrigée sur la somme. Le CA annuel est hors TVA, comme la marge. Le texte dit « CA annuel hors TVA ». Au banc : 210 834 € → 198 900 €. | panel/src/rapports_tfb.php, panel/public/dashboard/rapports.js | `3-B9-valorisation-*` ; tests_rapports (fixture à la TVA réelle de TF Buddy) |
| B10 · « Les 1 frais déjà saisis » (mineur) | fait | « à la place de celui de décembre 2026 », « Le frais déjà saisi pour décembre 2026 sera remplacé. » | panel/public/dashboard/frais.js | `3-B10-copier-avant/apres.png`, `3-D3-copier-apres.png` |
| D1 · gras dans les phrases | fait | Plus de `<b>` dans la synthèse du jour et du mois, dans la phrase de l'Efficacité, dans la valorisation ni dans le bandeau des Redevances. | rapports.js, redevances.js | `3-D1-*-avant/apres.png` |
| D2 · plusieurs « Payer » primaires | fait | Seule la facture due la plus ancienne garde `btn--primary`. Les autres passent en `btn btn--sm`. | redevances.js | `3-D2-redevances-payer-avant/apres.png` |
| D3 · confirmations du navigateur dans les Frais | fait | Supprimer, copier, ajouter sur plusieurs mois et annuler un ajout passent par la fenêtre `.confirm` du design system (« Revenir », action en `confirm__danger` ou `btn--primary`, Échap et le fond annulent). | frais.js (`confirmer`), dashboard.js (`frConfirmer`) | `3-D3-copier-apres.png`, `3-D3-supprimer-apres.png` (avant : `window.confirm`, textes ci-dessous) |
| D4 · signes mélangés | fait | « −10,15 € », « +0,80 € » (sans espace), « net −5 125 € » au téléphone. | rapports.js (`nf`, `sg`), resultat-mobile/mobile.js (`nf`) | `3-D4-*-avant/apres.png` ; tests_rapports (node) |
| A1 · « toute l'année » par défaut | fait | Le formulaire s'ouvre sur « ce mois seulement ». | dashboard.js | `3-A1-ajout-defaut-avant/apres.png` |
| A2 · dire d'où vient le CA | à décider | Le serveur renvoie `caSource` par magasin (période et jour). L'affichage sous le CA n'est pas fait. | — | — |
| A3 · tests des pages de transfert au format réel | fait (avec B4) | Fixture au format réel : espaces de milliers, deux sens, taux 6 et 21 %, pages 5/6 et 6/6, page refaite au-dessus de 1 000 €. | panel/bin/tests_rapport_transferts.php | 42 ok |
| A4 · un lecteur de montants partagé | à décider | La consigne interdit une fonction globale commune, d'où trois lecteurs identiques, un par module. | — | — |
| A5 · montrer le PDF refait ou l'original | à décider | Voir « À décider ». | — | — |

## Preuves serveur

**B5**. Ajout puis annulation sans jeton du magasin, au banc. Avant sur le code d'origine (8931), après sur `fix-p3` (8730) :

```
POST /api/cockpit/exploitation/frais/ajout   {"shop":"3","nom":"Assurance (fictif)","montant":120,"mois":"2026-12","repeter":"mois",…}
avant  HTTP 200  {"ok":true,"lot":"e88d…","mois":[{"mois":"2026-12","montant":120,"ok":true,"id":"503",…}],"crees":1,…,"gabarit":true}
après  HTTP 403  {"ok":false,"refus":true,"magasin":false,"texte":"TF Buddy n’ouvre l’ajout des frais qu’au compte du magasin : connectez-le (téléphone, PIN, code SMS)."}

POST /api/cockpit/exploitation/frais/annuler {"shop":"3","lot":"e88d…"}
avant  HTTP 200  {"ok":true,"annules":["2026-12"],"sansId":[],"refus":[],"error":null}
après  HTTP 403  {"ok":false,"refus":true,"magasin":false,"texte":"TF Buddy n’ouvre l’annulation d’un ajout de frais qu’au compte du magasin : connectez-le (…)."}
```

Avec le compte du magasin, tests_frais et tests_pnl_ht vérifient trois cas :
- le POST et le DELETE partent avec ce compte, et le corps ne contient plus `id_shop` ;
- le jeton d'un autre magasin est refusé sans aucun envoi ;
- un délai dépassé rend 504 « incertain » après une seule tentative, et 401 rend « magasin expiré ».

**B4**. `rtrLire` sur la fixture au format réel (« Total HT : 5 824.73 »), même texte :

```
avant  rtrLire : null (le PDF de TF Buddy part tel quel) ; rtrCentimes("5 824.73") = NULL
après  rtrLire : {"sections":[{"sens":"entrees","mois":"2026-11","ht":582473,"tva":34948,"ttc":617421,"factures":3,"tickets":4,…}]} ; rtrCentimes("5 824.73") = 582473
```

**B2**. TVA juste = TTC × taux ÷ (100 + taux).

| Cas | TVA de TF Buddy | TVA corrigée |
|---|---|---|
| Ticket de 100 € à 6 % | 6,00 € | 5,66 € |
| Ticket de 24,20 € à 21 % | 5,08 € | 4,20 € |
| Ticket déjà juste | tel quel | tel quel |
| Ticket fictif à deux taux | — | corrigée sur la somme, à moins de 0,15 € |
| Journée fictive de 53 tickets (6 %, 21 %, déjà justes, deux taux) | plus de 3 € de trop | à moins de 0,15 € de la juste |

Relevés gravés avant (sans détail des tickets), jours relevés par l'audit du 04/12 :

| Mesure | Avant | Après |
|---|---|---|
| Écart au Z, chaque jour | jusqu'à 16,03 € | moins de 5 € |
| Écart au Z, total des neuf jours | 75 € | 19 € |

Un jour (2 486,65 €) passe de 3,65 € au-dessus du Z à 4,28 € en dessous : sans le détail des tickets, la correction
reste une approximation.

**B1**. Les tests, en chiffres fictifs reprenant le cas du 03/12, couvrent :
- un jour vu par margin-heatmap à 3 137,30 € prend le Z, 2 938,16 €, garde son taux de marge (60 %) et ses 147 tickets ;
- un mois de 30 jours fait la somme des Z, et non celle de margin-heatmap ;
- le Z se lit et se grave avec le personnel et les frais ;
- un jour gravé avant le correctif est relu une seule fois ;
- la série du mois lit les Z gravés en une seule requête, sans appel au panel.

Nouveaux champs JSON :

| Route | Champ ajouté |
|---|---|
| `/exploitation/periode` | `caSource` par magasin, par exemple « rapport de caisse de TF Buddy (Z) » ou « … (Z) sur 29 jours, mesure du panel (margin-heatmap) sur 1 jour » |
| `/exploitation/jour` | `caSource` |
| `/dashboard/rapports/efficacite` | `valorisation.base = "ht"` |

**Textes avant de D3** (dialogues du navigateur) :
- « Copier les frais de novembre 2026 dans décembre 2026 ?\nLes 1 frais déjà saisis pour décembre 2026 seront remplacés. »
- « Supprimer ce frais dans TF Buddy ?\nComptable · 350,00 € · 05/12 »
- « Supprimer au panel les lignes créées par cet ajout ? »

## À décider

1. **B1, le reste.** Trois écrans ne sont pas passés au Z.
   - **Année** (`/stores/perf`, `sales/kpis` par mois). Novembre à Gosselies : 66 005,85 € contre 65 824,46 € au PDF.
     Proposition : le `sales_before_corrections` de `monthly-summary` par mois, soit une lecture par magasin et par an,
     gardée une fois le mois clos. La route sert aussi le tableau des magasins des autres parts.
   - **Série des semaines** (S12 et N-1, `ventes_semaines.php`, margin-heatmap par mois). La série du 23 au 29/11 fait
     15 021,25 € au panel. Passer au Z demande le Z de chaque jour sur trois ans. Proposition : la moisson du cron (qui lit
     déjà le daily-summary de chaque jour de l'année et de la précédente) regrave les jours sans Z, puis la série somme les
     Z gravés. Il faut accepter ces lectures en plus.
   - **Analyse** (`product-category-groups`). Novembre : 66 216,86 €, et 23 jours diffèrent de la Semaine de −44,70 à
     +34,84 €. C'est la route de TF Buddy (voir « À dire à TF Buddy »).
   - Ailleurs : le CA d'aujourd'hui suit lui aussi le Z (total en cours). La répartition par heure reste celle de
     margin-heatmap. Dans la série du mois de l'Opérationnel, la barre d'hier reste au CA de margin-heatmap jusqu'à sa
     gravure, le lendemain.
2. **Efficacité.** Elle montre le CA après corrections (`total_sales` : 65 763,36 € en novembre), les autres écrans le
   CA avant corrections (Z : 65 824,46 €). Garder les deux, ou passer l'Efficacité au CA avant corrections ?
3. **A2.** Afficher `caSource` sous le CA du Mois et de l'Opérationnel, avec l'écart au Z s'il dépasse 1 € ? Une fois B1
   corrigé, ce n'est utile que lorsqu'un jour reste sans Z.
4. **A4.** Un lecteur de montants commun (`assets/js`) contredit la règle « pas de fonction globale partagée ». Les trois
   lecteurs sont aujourd'hui identiques et testés chacun.
5. **A5.** Pour dire « pages de TF Buddy telles quelles », il faut un repère du serveur qui distingue « pages de transfert
   présentes mais non refaites » de « pas de pages de transfert ». Proposition : `X-Document: tel-quel` posé par
   `rtrRefaire`, lu dans l'en-tête de l'aperçu de `doc.js`, qui est un fichier partagé.

## À dire à TF Buddy

- **La TVA « TTC × taux ».** Elle concerne :
  - `tax_amount_after_discount` des tickets (`/shops/{s}/transactions`) ;
  - la TVA et le net du daily-summary et du monthly-summary (`total_tax`).

  TF Buddy écrit 6,00 € de TVA pour 100 € à 6 %, au lieu de 5,66 €. Le cockpit corrige de son côté. Côté TF Buddy,
  c'est à corriger à la source.
- **Trois chiffres d'affaires différents pour le même jour.**

  | Source | Gosselies, 03/12 |
  |---|---|
  | margin-heatmap `ca`, daily-summary `income`, sales/kpis `ca` | 3 137,30 € |
  | `sales_before_corrections` (Z) | 2 938,16 € |

  Les tickets sont les mêmes partout. Que compte en plus `income` ?
- **`product-category-groups`.** La somme de novembre (66 216,86 €) ne tombe ni sur le Z ni sur margin-heatmap.

## Textes à mettre à jour

- Valorisation de l'Efficacité : « CA annuel hors TVA … × marge nette … » (fait dans l'écran). Toute documentation qui
  décrit la valorisation « comme le panel » doit dire qu'elle est désormais hors TVA.
- `/exploitation/periode`, champ `source` : « CA du rapport de caisse (Z) et taux de marge brute mesuré, par jour ; … ».
- À signaler hors de la part 3 : le CA net du consultant (`ca_net_mois`, e-mails) et la vérification du CA
  (`con_verif_ca.caisse_tva`) gardent la TVA « TTC × taux » de TF Buddy. Le P&L hors TVA la corrige à la lecture
  (`phPartTfb`), mais pas ces deux écrans.
- La tablette « Objectifs » (panel/src/tablette_objectifs.php) compte encore le CA de margin-heatmap, hors part 3.

## Tests

| Commande | Résultat |
|---|---|
| `php panel/bin/tests_rapports.php` | 143 ok, 0 KO (133 avant) |
| `php panel/bin/tests_rapport_transferts.php` | 42 ok, 0 KO (33 avant) |
| `php panel/bin/tests_tresorerie.php` | 87 ok, 0 KO (73 avant) |
| `php panel/bin/tests_frais.php` | 90 ok, 0 KO (61 avant) |
| `php panel/bin/tests_redevances.php` | 52 ok, 0 KO |
| `php panel/bin/tests_pnl_ht.php` | 122 ok, 0 KO |
| `php panel/bin/tests_stats_ventes.php`, `tests_jauges.php`, `tests_barre.php`, `tests_equipe.php`, `tests_reglages.php`, `tests_videos.php` | tout passe |
| `consultant/bin/tests_differes.php`, `tests_evolution_pro.php`, `tests_suivi.php`, `tests_verification.php` ; `marketing/bin/tests_canaux.php`, `tests_fonds_relais.php` | tout passe |
| `php shared/bin/tests_noms_globaux.php` | 345 fichiers, 5 560 fonctions, aucune en double |
| `php shared/bin/test_chargement.php` | tous les points d'entrée se chargent |
| `php pilotage-reseau/tests/hr/run.php` | 141 ok, 0 KO |
| `php -l` sur chaque PHP touché, `node --check` sur chaque JS touché | sans erreur |
