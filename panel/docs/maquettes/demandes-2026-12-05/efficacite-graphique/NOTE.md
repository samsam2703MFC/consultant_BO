# Rapports › Efficacité : le graphique d'une colonne (maquette)

Ceci est une maquette. Rien n'est codé dans l'arbre principal avant la décision de Sam.

Les captures sont faites au banc, avec TF Buddy simulé et des données **fictives** (le magasin 3 du banc, et
`bancRptInsights` pour les magasins fictifs du réseau). `capturer.cjs` les refait.

## Demande de Sam (05/12/2026)

> « on click sur une colonne, sortir le graphique avec les douze derniers mois glissants avec les résultats du magasin
> (et la moyenne réseau en gris) ; faire un mockup avec screenshot puis on décide »

## Aujourd'hui (`avant.png`)

Les en-têtes du tableau ne font rien. La moyenne du réseau ne se voit que dans l'onglet Réseau, un mois à la fois.

## Proposé

- **Le geste** : un clic sur l'en-tête d'une colonne ouvre son graphique.
  - Les colonnes concernées : Tickets, CA TTC, B2B, Webshop, Panier, Matière, Personnel, Pertes, Résultat.
  - L'en-tête choisi passe en bordeaux, souligné.
  - Un second clic, `×` ou Échap ferment le graphique. Dans la variante B, un clic à côté le ferme aussi.
  - « L'an dernier » n'a pas de graphique : c'est déjà une comparaison.
- **Les mois** : les 12 derniers mois **complets**, de décembre 2025 à novembre 2026. **Le mois en cours n'est pas
  compté** (recommandé).
  - Le 5 du mois, un mois entamé ferait plonger Tickets, CA et Webshop. Le marquer « en cours » ajouterait du texte
    pour un point qu'on ne peut pas lire.
  - La fenêtre ne dépend pas de la période choisie au-dessus du tableau.
- **La forme : une courbe** (recommandée), pour toutes les colonnes.
  - Deux séries sur 12 mois se lisent mieux en lignes qu'en barres groupées. Au téléphone, 24 barres ne tiennent pas.
  - Un mois sans chiffre coupe naturellement une ligne : c'est le trou demandé.
  - L'axe suit les valeurs et ne part pas de 0, comme toute courbe. Les écarts y paraissent donc plus grands.
- **Les couleurs, sans couleur neuve** :
  - le magasin en `--chart-real` (`#B03048`), trait de 2 px avec des points ;
  - le réseau en `--muted` (`#7a736a`), trait tireté de 1,5 px ;
  - la grille en `--line`, les libellés en `--muted` et `--faint`.
  - Ce sont les choix de l'Analyse (`analyse.js`, « vous » et « les autres magasins »).
  - Le gris et le bordeaux sont trop proches pour un daltonien (validateur : ΔE 5,4 en deutéranopie). Le tireté et les
    points les distinguent aussi.
  - Une légende de deux mots : « Votre magasin », « Moyenne du réseau ». Au survol d'un mois, une bulle donne les deux
    chiffres.
- **Les trous** : un mois sans ventes, un « — » (par exemple le résultat que TF Buddy ne donne pas, février sur les
  captures) ou un mois où TF Buddy ne compare pas (422) coupent la ligne. Ils ne comptent jamais pour zéro.
- **Une colonne sans moyenne réseau** (Webshop) donne la courbe du magasin seul, avec une ligne :
  « TF Buddy ne donne pas de moyenne du réseau pour le webshop. »

### A · Sous le tableau, dans la page (`apres-A.png`)

Le graphique s'ouvre entre le tableau et la note, et la page y descend. Avec 12 mois et le total, le tableau fait
environ 900 px : le graphique est sous la ligne de flottaison, loin de l'en-tête qu'on vient de cliquer.

### B · Dans une fenêtre (`apres-B.png`) — **recommandée**

- La fenêtre s'ouvre là où l'on est. Le tableau reste derrière, sous le voile du design system.
- Elle fait 820 px au plus, avec la carte et le titre de 16 px des fenêtres.
- Elle se ferme par Échap, `×` ou un clic à côté.
- Elle tient aussi sur un écran étroit (`telephone-B.png`, `telephone-webshop.png`, 390 px) :
  - elle prend toute la largeur, posée en bas ;
  - les mois sont écrits par leur initiale ;
  - l'année n'apparaît que sous janvier.

**Le téléphone** : sous 560 px, le dashboard prend sa forme téléphone. Celle-ci n'a pas Rapports : seulement le jour,
la semaine et le menu « Plus » (`MB_PLUS`). Les deux captures à 390 px sont donc prises avec `&mobile=0` : c'est la
forme du bureau sur un écran étroit (une tablette, une petite fenêtre, ou Rapports au téléphone un jour).

## D'où vient la moyenne du réseau, colonne par colonne

**Une seule source : `GET /panel/shops/{s}/insights?year=&month=`.** Le cockpit la lit déjà dans `ep_rapports_reseau`
(route `/dashboard/rapports/reseau?mois=`), dont il prend le champ `metrics.{mesure}.network_avg`.

**Coût** :
- un appel par mois, soit **12 appels pour 12 mois** ;
- chaque appel rend toutes les mesures, donc ces 12 appels servent à toutes les colonnes ;
- un 422 (moins de trois magasins) fait un trou.

**Les autres sources cherchées ne conviennent pas** :
- `ep_dashboard_analyse_reseau` (`/dashboard/analyse/reseau`) compare un produit ou une famille ramenés à la taille du
  magasin, pas les mesures de l'efficacité ;
- le swagger n'a aucune route réseau sur plusieurs mois pour un magasin ;
- `/owner/network/sales/trend` est du domaine du propriétaire, pas du jeton du magasin, et n'a pas été appelée.

| Colonne | Moyenne du réseau | Champ de `insights` | Le graphique |
|---|---|---|---|
| Tickets | oui | `transactions_count.network_avg` | tickets du mois |
| CA TTC | oui | `revenue.network_avg` | CA du mois |
| B2B | oui, en **clients** | `b2b_clients_count.network_avg` | **clients B2B** (le réseau ne donne pas de montant B2B) |
| Webshop | **non** | — | commandes (retraits + livraisons), le magasin seul |
| Panier | oui | `avg_ticket.network_avg` | panier moyen |
| Matière | oui | `material_cost_pct.network_avg` | % |
| Personnel | oui | `employee_cost_pct.network_avg` | % |
| Pertes | oui | `waste_pct.network_avg` | % |
| Résultat | oui, en **marge** | `net_margin_pct.network_avg` | **marge nette %** (le réseau ne donne pas de résultat en €) |

**Le magasin** : une lecture `GET /dashboard/rapports/efficacite?du=<M-12>&au=<M-1>`.
- Elle fait les deux résumés mensuels de TF Buddy (la période et l'an d'avant), plus les compléments de matière et de
  pertes, seulement pour les mois où ils manquent.
- Le cockpit ne garde rien. Les lectures restent dans la mémoire de la page, comme celles des autres onglets.

## À coder (si Sam choisit B)

- `rapports.js` : le prototype `graphique.diff` (hors commit).
  - Il contient `GCOL`, `grapheLire`, `grapheSvg`, `graphe`, les en-têtes en boutons (`gTh`), le geste `graphe` et
    Échap.
  - Il garde les deux places derrière `&graphe=page`. Le drapeau est à retirer une fois la place choisie.
- `rapports.css` : les règles `.rpt-g-*`, dans le même diff.
- Le prototype appelle le cockpit 13 fois : `efficacite` une fois, `reseau` douze fois. Il les prend aux routes qui
  existent déjà, sans changer le serveur.
- Mieux, en production : une route `GET /dashboard/rapports/reseau/mois?du=&au=`.
  - Elle ferait les 12 `insights` en parallèle (`achParallele`) et ne rendrait que `{mois: {mesure: network_avg}}`,
    sans `ranking`, sans `leader_value` et sans les noms.
  - Cela ferait un seul appel du navigateur au cockpit, et le même nombre d'appels à TF Buddy.
  - Le cockpit ne garderait rien.
- La lecture du magasin pourrait se passer du résumé de l'an d'avant (`n1`), avec un paramètre, pour gagner un appel.

## Tests (à écrire avec le code)

- **Harnais node de `tests_rapports.php`** :
  - le clic sur un en-tête lit `e|M-12|M-1` (sans le mois en cours) et `r|…` pour les 12 mois, et ne lit pas `r|…`
    pour Webshop ;
  - un second clic, `×` et Échap ferment ;
  - changer d'onglet ferme ;
  - le prototype protège déjà `document.addEventListener`, absent du harnais.
- **`grapheSvg`** :
  - un `null` coupe la ligne et ne donne jamais un point à 0 ;
  - un point isolé reste un point ;
  - un mois en 422 fait un trou gris ;
  - une colonne sans aucune valeur réseau donne la courbe seule et sa ligne.
- **Si la route `reseau/mois` est faite** : 12 lectures en parallèle ; le 422 rend `null` ; rien de `ranking` ni de
  `leader_value` ne sort ; au plus 12 mois.
- **Vérifié sur le prototype** (au banc) :
  - ouvrir, cliquer dans la fenêtre (elle reste), Échap, clic à côté et `×` (elle se ferme) ;
  - aucune erreur de page ;
  - `tests_rapports.php` : 173 ok ;
  - `tests_noms_globaux` et `test_chargement` verts.

## Incertain (lectures réelles à faire par la session principale)

- **Les définitions d'`insights` face au tableau.** Il faut lire un mois réel (Halle, novembre) et comparer
  `your_value` à la valeur de la colonne.
  - Le tableau compte la matière en part du CA hors TVA, le personnel et les pertes en part du CA TTC, et la marge
    nette sur le hors TVA.
  - TF Buddy calcule `material_cost_pct`, `employee_cost_pct`, `waste_pct`, `net_margin_pct` et `revenue` (TTC ou hors
    TVA ?) dans son API. Le code n'est pas dans TFB-Panel, qui ne fait que les relayer.
  - Si les bases diffèrent, les deux lignes ne se comparent pas. Le magasin devrait alors prendre `your_value` (même
    définition que le réseau), au risque de ne plus coller au tableau. C'est une décision à prendre.
- **L'historique d'`insights`** : TF Buddy rend-il bien un mois vieux d'un an ? À partir de quand répond-il 422 ? La
  moyenne compte-t-elle le magasin lui-même ? (Le banc le compte.)
- **Le temps de réponse** de 12 `insights` en parallèle sur le vrai TF Buddy, non mesuré.
- **La matière que le cockpit calcule** (quand TF Buddy n'en donne pas) se compare-t-elle à la moyenne de TF Buddy, qui
  ne la calcule peut-être pas de la même façon ?
- **Pour Sam** :
  - B2B en nombre de clients, et Résultat en marge %, puisque c'est ce que le réseau donne. Est-ce que ça lui va ?
  - Faut-il un axe à partir de 0 pour les montants et les nombres ?
  - Faut-il Rapports au téléphone ? (Il n'y est pas aujourd'hui.)

## Lecture réelle (session principale, 05/12/2026, GET seulement par le cockpit en ligne)

- `insights` ne rend la moyenne du réseau que pour quatre mesures : `revenue`, `transactions_count`, `avg_ticket`,
  `avg_products_per_transaction`. Rien pour B2B, matière, personnel, pertes, marge nette : le magasin n'a pas de ligne
  grise sur ces colonnes, seulement sa courbe et une ligne qui le dit (comme le Webshop sur la planche). Les lignes grises
  de Matière et Résultat sur la planche ne se produiront donc pas avec TF Buddy tel qu'il est.
- `revenue` est le CA TTC du tableau, au centime ; tickets et panier aussi : les deux lignes se comparent.
- Un mois vieux d'un an répond (200), avec la moyenne des magasins qui vendaient ce mois-là ; le magasin y est vide s'il
  ne vendait pas encore.
- Le nombre de magasins de la moyenne est rendu (`shop_count`) ; le magasin y semble compté.

## Alignement Webshop (`webshop-avant.png`, `webshop-apres.png`)

Sam, 05/12/2026 : « faire en sorte d'aligner les montants et les ref (20 retraits) sur les mêmes lignes ».

- **Aujourd'hui** : `webDe` (`rapports.js`) écrit d'abord « 68 retraits », puis les livraisons et le montant en `.sub`
  dessous. B2B, CA et Tickets écrivent la valeur d'abord. Sur une même ligne, le montant du webshop est donc deux
  lignes plus bas que ses voisins.
- **Proposé** :
  - le montant en première ligne ;
  - dessous, une seule ligne `.sub` : « 68 retraits · 15 livraisons », les livraisons seulement s'il y en a,
    « 3 livraisons » seules s'il n'y a pas de retrait ;
  - un mois sans retrait ni livraison garde « — » ;
  - la ligne Total suit, puisqu'elle passe par le même `webDe`.
  - La ligne du mois perd une hauteur de texte.
  - La colonne s'élargit un peu (« 68 retraits · 15 livraisons » ne se coupe pas). À vérifier au banc sur un écran
    de 1280 px avant de coder.
- **Le diff** : `webshop.diff`, une fonction changée, hors commit. Il s'applique seul ou avec `graphique.diff`, dans
  n'importe quel ordre. `tests_rapports.php` reste à 173 ok (le test « le webshop en mots » passe toujours).

## Décision et code (05/12/2026)

Sam : « B, ok, a, oui » — la fenêtre (B) ; les 12 derniers mois complets ; sans moyenne de TF Buddy, le magasin seul et
une phrase qui le dit (a) ; le webshop aligné. Codé : `GET /dashboard/rapports/reseau/mois` (`ep_rapports_reseau_mois`,
une lecture pour les 12 mois au lieu de 12), B2B et Résultat tracés en euros (la valeur de la colonne, puisque le réseau
n'a rien à mettre à côté). Captures du code au banc : `code-ca.png`, `code-resultat.png`, `code-webshop.png`
(`ETAPE=code node capturer.cjs`). Tests : `php panel/bin/tests_rapports.php`.

## Le webshop lu dans ses commandes (05/12/2026)

Sam, devant Halle (des « retraits » de mars à août, rien depuis septembre, alors que le webshop n'est en route que depuis
la fin de l'été) : « vérifie le webshop ». Le résumé mensuel de TF Buddy compte les tickets payés « webshop » (paiement de
type 15, `revenue_dashboard.twig` du panel), pas les commandes : à Halle, des tickets du comptoir de mars à août, et
aucune des vraies commandes depuis septembre (payées autrement). Sam : « oui ». La colonne lit maintenant
`/shops/{s}/client-orders` mois par mois, de front : les commandes `is_webshop`, retrait ou livraison
(`fulfilment_mode`), leur montant (`total_value`), sans les annulées ; un mois pas lu : « pas lu », et pas de total.
Rien n'est gardé. Capture au banc : `code-webshop-commandes.png` (`ETAPE=commandes`, données fictives du banc).
