# Revenu N face à N-1 — Gosselies

**Statut : codé le 17/12/2026** dans Les chiffres › Année (Sam : « Dans le dashboard Année ») ; voir « Le code » en bas.
Demande du 17/12/2026 (Sam) : « Max à Gosselies check, il faut revoir ceci dans son
intégralité, les données chiffrées ne sont pas bonnes. Novembre 2025 65 637,31 et novembre 2026 65 824,46 €, et le tableau
fausse toutes les données calculées encore. »

## Avant : `avant-panel-tfb.png`

La capture est l'écran **Analyses › Revenus du panel TF Buddy** (`views/analysis/revenue_dashboard.twig` du dépôt
ThaiZu/tfb-panel, données `GET /shops/{s}/statistics/monthly-summary`), pas un écran du dashboard. Le dashboard ne
reprend pas cette page (audit `docs/audit-reprise-2026-12-04/E-equipe-analyses.md`, § 5 : « Position face aux objectifs »
absente, « Graphique N vs N-1 » partiel).

## Ce qui est vérifié (lu dans TF Buddy le 17/12/2026, lecture seule, `donnees-gosselies.json`)

Les chiffres de Max sont ceux du **rapport de caisse (Z)** : `sales_before_corrections`.

| | Z (Max, dashboard) | `total_sales` (panel, après corrections) | `sales/kpis` (lignes de vente) |
|---|---|---|---|
| novembre 2025 | **65 637,31 €** | 65 637,31 € | 66 115,62 € |
| novembre 2026 | **65 824,46 €** | 65 763,36 € (−61,10 € corrigés) | 66 005,85 € |

TF Buddy a donc trois « CA du mois » qui ne tombent pas pareil ; le dashboard suit le Z (décision 07 de l'audit complet).

## Ce que la page du panel calcule mal (lu dans son code)

1. **Le CA est celui d'après corrections** (`total_sales`), pas le Z : novembre 2026 montré à 65 763,36 € au lieu de 65 824,46 €.
2. **N face à N-1 pas à date égale** : « Année en cours » prend janvier → décembre 2026, décembre entamé compris (17 jours,
   43 977 €), face à toute l'année 2025, décembre complet (75 642 €). Le revenu 659 600 € paraît en baisse de 3,2 % ;
   à date égale (janvier → novembre) il est en **hausse de 1,6 %** (615 683 € face à 605 806 €).
3. **Position par rapport aux objectifs : une période face à l'objectif d'un mois.** Les valeurs sont les totaux de la
   période (47 058 transactions, 659 600 €) et les seuils ceux d'un seul mois (le dernier qui en a) : l'aiguille des
   transactions est hors d'échelle, les repères se chevauchent (« 60000 »).
4. **Déchets 0,0 %** : le panel lit `waste_cost`, que `monthly-summary` ne rend pas ; le zéro est inventé.
5. **Coût des matières et marge nette « — »** : TF Buddy rend `material_cost: null` chaque mois (`COST_INCOMPLETE`).
   En novembre 2026, 2 565 lignes sur 10 767 n'ont pas de coût (24 %), contre 3 % jusqu'en septembre : la bascule sur les
   prix de référence (octobre) a fait sortir des recettes sans coût.
6. **Bases mélangées** : personnel et frais en % du CA TTC, matière et marge en % du CA hors TVA.
7. **Coût du magasin 41,8 %** : les frais du magasin dans TF Buddy valent 17 900 €/mois jusqu'en mai, 25 000 €/mois
   depuis juin et **36 000 € en novembre**. Un magasin à 55 000 € de CA ne paie pas cela : saisie à vérifier avec Max
   (frais annuels saisis au mois, doublons ?). Le personnel (6 000 à 9 000 €/mois, 12,5 %) paraît bas aussi.
8. **Δ du tableau = mois précédent**, pas l'an passé, sur une page titrée « année en cours vs année précédente » ; la
   ligne de total compte le mois entamé.

## Après : `apres.png` (`apres.html`, régénéré par `python3 generer.py`)

Le même contenu, juste : le Z partout ; janvier → novembre face aux mêmes mois (décembre hachuré, « pas comparé », comme la
bande de l'Année du dashboard) ; Δ face à N-1 ; personnel et frais au CA hors TVA, les frais au-dessus de 30 % en
bordeaux avec leur montant ; la matière « non lue » avec le nombre de lignes sans coût, au lieu d'un faux pourcentage ;
plus de colonne Déchets. Tableau sobre, l'état par la couleur du texte. Pas d'objectifs : ceux du panel ne se lisent
qu'avec le compte du magasin (`/panel/shops/{s}/targets`) ; un objectif se compare à la même période (un mois à un mois,
l'année à la somme des douze mois).

## À décider

1. Où le mettre : une page du dashboard (Les chiffres › Année, à la place du « Détail des mois », ou un onglet
   « N face à N-1 »), ou seulement un signalement à TF Buddy des points 1 à 8 (nous ne pouvons pas changer son panel) ?
2. Les frais de Gosselies (25 000 € puis 36 000 €/mois) : les vérifier avec Max avant toute lecture des pourcentages.
3. Les recettes sans coût depuis octobre : à corriger dans TF Buddy, sinon pas de food cost ni de marge.

## Décidé (17/12/2026)

1. Sam : « Dans le dashboard Année ». Le bloc s'ajoute sous la bande des douze mois ; « Le détail des mois » reste replié.
2. et 3. restent ouverts (voir « Le code », plus bas).

## Le code : `code-annee-n1.png`, `code-annee-n1-etroit.png`

Les chiffres › Année, sous la bande des douze mois : la carte « {Y} face à {Y-1} · au rapport de caisse »
(`anN1`, `cleAnN1`, `cheminAnN1` de `public/dashboard/dashboard.js`, `.an-n1-*` de `dashboard.css`). Elle lit la route de
Rapports › Efficacité (`GET /dashboard/rapports/efficacite?shop&du={Y}-01&au={Y}-12`, ou jusqu'au mois en cours), qui lit
déjà le Z et l'an passé ; aucune route nouvelle.

- En tête : CA, évolution, tickets et panier **sur les mois clos qui ont un N-1** (janvier → novembre), le mois en cours
  dit à part.
- Une ligne par mois : CA au Z (et ce que les corrections ont changé ensuite, « −61,10 € corrigés ensuite »), CA N-1, Δ
  face à N-1, tickets, panier, dont B2B, personnel et frais **au CA hors TVA** (en bordeaux au-dessus des seuils du réseau,
  `meta.seuils` : 17 % et 13,5 %), matière, pertes. Le total : les mêmes mois clos.
- Ajouté au serveur (`rptMoisVentes`, `ep_rapports_efficacite`) : `fraisMontant` (le `shop_cost` de TF Buddy),
  `corrections` (après − Z) et `n1Tickets`.

Ce qui diffère de la maquette :

- **La matière n'est plus « non lue »** : c'est celle de l'Efficacité (le cockpit la calcule sur les lignes au coût
  connu, « sur N % du CA »).
- **Un coût de recette à vérifier est écarté** (vu sur les vraies données : 89,6 % de matière en avril). TF Buddy marque
  COMPLETE des recettes au coût faux : 19 lasagnes vendues 199,50 € « coûtent » 14 330,75 €, 9 cannellonis 6 785,84 €.
  Une ligne vendue dont le coût dépasse le double de son CA hors TVA sort du calcul comme une recette sans coût
  (`RPT_MATIERE_DOUTEUX`, `rptMatiereDe`) et se nomme : « N recettes à vérifier », les noms au survol
  (`matiereEcartes`). Gosselies passe de 47,7 / 89,6 / 67,0 % (mars, avril, mai) à 31,6 / 37,1 / 36,1 %. La règle vaut
  aussi pour Rapports › Efficacité, dont le « % sans coût » compte désormais ces lignes.
- **La colonne Pertes** est gardée (les pertes déclarées, lues par `products/waste`), pas les « Déchets » du panel.
- **Les seuils** sont ceux du réseau, pas 30 %.

Recettes écartées à Gosselies en 2026 (à corriger dans TF Buddy) : Lasagne Jambon & Bolognaise, les trois Cannelloni,
Rocher Coco (pièces), Gâteaux Anniversaire Fruits (par personne), Gâteaux d'Anniversaire Chocolat et Fruits « Chiffre »,
Entremet 120Ø Petit Louis.

Restent ouverts : les frais de Gosselies (25 000 € puis 36 000 €/mois : 51 à 58 % du CA hors TVA) à vérifier avec Max ;
les recettes sans coût depuis octobre (la matière de novembre ne porte que sur 73 % du CA).

Banc : `banc/efficacite_reelle.php` fait tourner le vrai `ep_rapports_efficacite` sur les vraies lectures de TF Buddy
(GET seulement, par le proxy d'une session cloud) ; `node capturer-code.cjs <efficacite.json>` pose cette réponse dans le
vrai dashboard au banc (`docs/maquettes/clients-panel/banc/banc.php`). Tests : `php panel/bin/tests_rapports.php`.
