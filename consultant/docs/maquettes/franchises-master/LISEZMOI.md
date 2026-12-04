# Franchisés Master — zones, cheptels, redevances

**Statut : maquette du 03/12/2026, à valider. Rien n'est codé.**

Demande (Sam, 03/12/2026) : les consultants « accompagnement » sont des **Franchisés Master**. Ils ont une zone
géographique, et tout magasin qui y ouvre entre dans leur **cheptel**. Ils touchent **1,5 % du CA** de ces magasins,
taux réglable, pour la formation du personnel et le suivi opérationnel. La redevance n'est due en entier que si les
magasins sont bons : **Google 30 %, tâches 30 %, objectif 30 %, visites 10 %**. Un critère manqué retire sa part.
Les tâches se comptent **par paliers** : 100 % des tâches faites donne toute la part, 90 % en donne 90 %, 80 % en donne
80 %. **Tout est réglable.** Le Master est payé pour que ce que la marque demande soit fait : le franchiseur doit être sûr
que ce qu'il demande est fait, et les Masters sont payés pour le suivre.
Les Masters sont aussi **intéressés à la valeur du réseau, par des actions fantômes** : on prend la valeur de leur
cheptel et celle du réseau complet, et ils touchent une **prime de 1 ‰ de la valeur totale du réseau**.

La zone du Master se fait dans le back-office consultant, avec la même technique que les zones de chalandise des
magasins dans le CRM : des codes postaux choisis sur la carte. La marque a deux entrées dans le rail. Le Master voit
lui-même son tableau, sur une page à part : `/masterzone/`.

## Les captures

| Fichier | Ce qu'elle montre |
|---|---|
| `planche.png` | avant / après, côte à côte |
| `a-avant.png` | le cockpit aujourd'hui : pas de Master dans le rail ; ce qu'il sait des magasins (chiffres réels) |
| `b-zones.png` | marque › Franchisés Master › **Zones & cheptels** : la carte des zones et le tableau des Masters (CA moyen, montant à 1,5 %) |
| `c-redevances.png` | marque › Franchisés Master › **Rémunération** : la redevance du mois (magasin par magasin, les quatre critères, la part due) et les **actions fantômes** (valeur de chaque magasin, du cheptel, du réseau ; prime de 1 ‰) |
| `d-zone.png` | marque › modifier la **zone d'un Master** : les outils du CRM (cercle, forme, commune, province, à la main), la liste des codes, un conflit |
| `e-masterzone.png` | la page **`/masterzone/`** du Master : son cheptel (CA, objectif, budget), sa carte, **ce que la marque demande** (tâches faites, pas faites, à relancer), sa redevance du mois, ses actions fantômes |
| `f-reglages.png` | marque › Rémunération › **Réglages** : le poids et les paliers de chaque critère, ce qui compte comme une tâche faite, le taux, la valeur d'un magasin, la prime |

Relancer : `node generer.cjs <codes_postaux.geojson> <cpBelgique.data.ts>` (deux fichiers du CRM, dépôt
`atelier-espace-candidat`, `app/crm/web/public/geo/` et `app/crm/web/src/`), puis
`php -S 127.0.0.1:8099 -t <racine du dépôt>` et `node capturer.cjs`.

## Ce qui est réel, ce qui est inventé

- **Réel**, lu par l'API TF Buddy le 03/12/2026 (`sources.json`) :
  - les quatre magasins et leur code postal : Corbais 1435, Gosselies 6041, Halle 1500, Sombreffe 5140 ;
  - leur CA HT mensuel de décembre 2025 à novembre 2026 (somme de `sales_net` par mois) ;
  - le taux « assistance » de leur fiche TF Buddy.
- **Réel** aussi : les contours des codes postaux et les communes, tels que le CRM les utilise.
- **Inventé** :
  - les deux Masters (noms fictifs) et leurs zones ;
  - les zones de chalandise des magasins : un cercle de 8 km autour du code postal, alors que le vrai écran les lira dans le CRM ;
  - les notes Google, les tâches (demandées, faites, et le nom de celles pas faites), les visites, les objectifs et les budgets.

## Les règles montrées

- **Le cheptel se déduit** : un magasin appartient au Master dont la zone contient son code postal. Rien n'est à
  refaire quand un magasin ouvre.
- **Un code postal n'appartient qu'à un Master**, comme dans le CRM. Un code déjà pris est refusé et nommé.
- **CA moyen** : le CA HT par mois, en moyenne sur les mois complets des 12 derniers mois. Le mois d'ouverture de
  Halle (février) n'en est pas un.
- **Redevance du mois** : taux × CA HT du mois × la part due. La part due est la somme des points gagnés : pour chaque
  critère, son poids × le pourcentage du premier palier atteint ; sous le dernier palier, 0. Un critère à un seul
  palier est en tout ou rien. La règle est calculée **magasin par magasin**.
  Exemple : Sombreffe a une note Google de 4,3, sous 4,5 (0 sur 30), et 91 % des tâches faites, palier 90 % (27 sur 30).
  Sa part due est de 67 %, soit 665 € au lieu de 993 €.
- **Les paliers proposés** : tâches ≥ 100 % → 100 %, ≥ 90 % → 90 %, ≥ 80 % → 80 % (Sam) ; Google ≥ 4,5, objectif
  ≥ 100 %, visites du cadre toutes faites, en tout ou rien, en attendant la décision. Poids, paliers et taux se règlent
  dans **Réglages** (`f-reglages.png`). Un changement vaut à partir du mois suivant.
- **Une tâche faite** se compte comme sur l'écran Contrôle des tâches : rendue dans le panel (photo, note du consultant
  ou statut fait). Le cockpit relève déjà chaque tâche, chaque magasin et chaque jour dans `con_tache_jour`
  (`consultant/src/taches_suivi.php`) : le taux du mois se lit là, sans nouvelle lecture du panel.
- **Le Master voit ce qui reste à relancer** : sur `/masterzone/`, les tâches demandées, faites, pas faites, et le nom
  des tâches pas faites, magasin par magasin.
- **Actions fantômes** : valeur d'un magasin = 0,7 × son CA HT annuel (réglable, méthode à choisir) ; valeur du
  cheptel = la somme de ses magasins ; valeur du réseau = tous les magasins, Halle compris. Prime de chaque Master =
  1 ‰ de la valeur du réseau : 2 535 640 €, soit 2 536 €. Sur `/masterzone/`, le Master voit la valeur de son cheptel
  et le total du réseau, pas le détail des magasins des autres.

## Ce qu'il faut décider avant de coder

0. **La valeur d'un magasin : quelle méthode ?** Le cockpit n'en calcule aucune : il la déclare en lacune
   (`ep_lacunes`, « le ValuationService du panel la calcule sans la stocker »), et l'API TF Buddy n'a pas de route
   de valorisation. La maquette prend 0,7 × le CA HT annuel. L'autre voie est un multiple de l'EBITDA, lu dans le
   P&L mensuel de chaque magasin. Il faut aussi décider : la prime est-elle versée chaque année, à la sortie du
   Master, ou autrement ? Est-ce 1 ‰ de la valeur totale, ou de sa hausse depuis l'entrée du Master ?

1. **Le taux : où le régler ?** La fiche TF Buddy de chaque magasin a déjà `royalty_assistance_percentage`. Il vaut
   1,5 % à Halle et Sombreffe, 0 à Corbais et Gosselies, et rien ne le calcule. Deux choix : lire ce champ
   (réglage par magasin, dans TF Buddy), ou garder un taux par Master au cockpit, comme sur la maquette.
2. **Les paliers des autres critères**. Les tâches sont en paliers (100 / 90 / 80 %). Google, l'objectif et les
   visites sont en tout ou rien sur la maquette : faut-il aussi des paliers, par exemple objectif ≥ 100 % → tout,
   ≥ 90 % → 90 % ? Et une tâche « faite » : rendue suffit-il, ou faut-il qu'elle soit **validée par le contrôle**
   (note du consultant ou de l'IA) ? Le second choix est plus sûr, mais un contrôle en retard ferait baisser le taux.
3. **La règle par magasin ou pour tout le cheptel ?** La maquette la calcule par magasin.
4. **L'objectif et le budget : quelle source ?** Les objectifs de TF Buddy (`/consultant/shops/{id}/targets`), ou
   le budget du cockpit (`con_shop_budget`) ?
5. **Les visites : de qui ?** Celles du Master lui-même dans ses magasins, ou le cadre de visite de chaque magasin,
   tous consultants confondus ?
6. **La connexion du Master à `/masterzone/`.** Il doit ne voir que son cheptel. Aujourd'hui, seuls le siège et les
   franchisés se connectent au cockpit. Le Master est un consultant TF Buddy : son compte consultant pourrait être
   la porte d'entrée.
7. **Les zones de chalandise des magasins** sont rangées par emplacement dans le CRM (`crm_opp_zone_cp`), sans lien
   avec un magasin TF Buddy. Il faut une route de lecture dans l'API d'intégration du CRM, comme `scouting-reseau`.
   Le lien se fait par le code postal du magasin.

## v2 de la rémunération (03/12/2026)

Sam : « rémunération sont 1 % par mois et 0.5 % cumulé sur l'année si le scoring et les objectifs de CA sont faits »,
« mettre les scoring dans leur page master », « note Google - % des objectifs CA - notes des tâches - résultat des
visites de marque (voir protocole) ». La redevance pondérée de 1,5 % ci-dessus est remplacée :

- **Chaque mois** : 1 % du CA HT de chaque magasin du cheptel, versé en entier (réglable : multiplié par le score).
- **Sur l'année** : 0,5 % du CA HT cumulé de janvier au mois choisi, acquis magasin par magasin quand son scoring de
  l'année (moyenne des scores des mois) atteint 80 et son objectif de CA de l'année (CA TTC sur budget) 100 %.
- **Le scoring** (sur 100) : note Google (4,5 / 4,3 / 4 → 100 / 80 / 50 %), % de l'objectif de CA (100 / 95 / 90 →
  100 / 80 / 50 %), notes des tâches (moyenne sur 5 des notes du contrôle, une tâche pas faite vaut 0 ; 4,5 / 4 / 3,5 →
  100 / 90 / 80 %), visite de marque (score du protocole sur 100, la dernière des 3 derniers mois ; 80 / 70 / 60 →
  100 / 80 / 50 %), 25 points chacun. Un critère sans mesure ne compte pas (réglable : 0 point). La note Google est celle
  du jour, la même pour tous les mois.
- **La page du Master** montre son scoring (le mois critère par critère, puis mois par mois) et sa rémunération.
- Tout reste réglable (Rémunération › Réglages) ; des réglages enregistrés avant la v2 sont ignorés.
- **Le bonus annuel** (Sam, 03/12/2026 : « le bonus annuel de 0,5 % payable en une fois sur l'année suivante suivant le
  scoring ») : le 0,5 % a son propre bloc, « Le bonus annuel {année} », versé en une fois l'année suivante (janvier par
  défaut, réglable) ; acquis magasin par magasin si le scoring de l'année atteint le seuil (et l'objectif de CA, condition
  gardée ; seuil à 0 : pas de condition). Le montant versé est celui de décembre ; avant, il est « à ce jour ».
- **Hors zone Master** (Zones & cheptels) : leur CA moyen par mois, et en gris la cible : ce qu'un Master toucherait au
  taux du réseau s'il prenait ces magasins (hors du total des Masters).
- **Magasins à ouvrir comptés** (Sam, 03/12/2026 : « mettre un toggle dans les magasins à ouvrir (on/off) pour le
  compter dans la rémunération du Master ») : allumé, le magasin entre dans la rémunération prévue du Master (Zones &
  cheptels, chaque mois et par an), au CA HT prévu par mois saisi (vide : la moyenne du réseau) ; éteint, il est montré
  sans être compté. La rémunération réelle reste celle des ventes.
- **Glisser-déposer** (Sam, 03/12/2026 : « faire un drag and drop pour déplacer les magasins dans les Masters ») : dans
  Zones & cheptels, une ligne de magasin (ouvert ou à ouvrir) se lâche sur un Master ou sur Hors zone Master. Puis
  (« déplacer un magasin et sa zone de chalandise dans un Master, et donc sa zone de chalandise change de couleur ») :
  le code postal du magasin et ceux de sa zone de chalandise passent dans la zone du Master, peints à sa couleur sur la
  carte, avec les magasins de ces codes ; une confirmation les liste, et les codes pris à un troisième Master. Lâché
  sur Hors zone Master, ceux de son Master sortent des zones.
- **Bonus annuel théorique** (Sam, 03/12/2026) : une colonne de Zones & cheptels, le 0,5 % d'une année au CA moyen,
  comme s'il était acquis ; « Par an » n'est plus que les 12 mois du 1 % (le bonus n'est pas compté deux fois).
- **Le % du bonus annuel en variable** (Sam, 03/12/2026) : il se change sur place dans le titre « Bonus annuel {année} »
  de Rémunération (le même réglage que Réglages › Bonus annuel), et la rémunération est recalculée.
- **La Belgique entière** (Sam, 03/12/2026 : « avoir un dézoom et la Belgique entière ») : au-dessus de la carte de
  Zones & cheptels, « Les zones » (le cadre serré) ou « Belgique entière » ; puis (« ou en haut avoir les provinces à
  cocher ») les onze provinces à cocher, la carte se cadre sur celles qui le sont.
- **Le bonus devient trimestriel** (Sam, 03/12/2026 : « Bonus annuel devient un bonus trimestriel ») : 0,5 % du CA HT
  du trimestre, acquis magasin par magasin si le scoring du trimestre (moyenne de ses mois) et l'objectif de CA du
  trimestre atteignent les seuils, versé en une fois le mois qui suit (avril, juillet, octobre, janvier). Le réglage du
  mois de versement disparaît ; « Bonus trimestriel théorique » (Zones & cheptels) = 0,5 % de 3 mois de CA moyen.
- **Le magasin pilote** (Sam, 03/12/2026 : « mettre une boule en or dans le magasin pilote de chaque Master ») : dans
  Zones & cheptels, une boule devant chaque magasin d'un Master (en pointillés au survol) ; un clic en fait son pilote
  (un par Master), un second le retire. Sur les cartes (cockpit et page du Master), le pilote est une boule en or cerclée
  de la couleur du Master ; la légende l'indique.
- **Le rôle du Master** (Sam, 04/12/2026 : « rajouter une page ce qui qualifie un master », « quelles sont ses
  responsabilités », « ils reçoivent 5 000 à la formation » — par franchisé formé —, « un 4e onglet avec les variables
  x ans, xx de scoring… et avec un export en PDF ») : Franchisés Master › **Le rôle du Master** (`r-role.png`) : ce qui
  qualifie un Master, ses responsabilités, ce qu'il touche ; l'ancienneté, le CA HT par an de son magasin (« faire au moins xxx euros dans son magasin », « par an c'est mieux », 04/12), le scoring et sa durée, la prime par franchisé
  formé se changent dans le texte (`mastersRole`). « Exporter en PDF » ouvre la page A4 à enregistrer (`r-role-pdf.png`).
  La prime de formation est écrite, pas encore calculée (« pour le moment seulement » sur la page).
- **Le magasin repris par la marque** (Sam, 04/12/2026 : « si un magasin a pendant 3 mois des résultats sous les 70,
  le magasin revient sous le giron de la marque, et les redevances jusqu'au retour à 80/100 reviennent à la marque » ;
  « écrite et calculée ») : `mstRepris` sur le scoring des 12 mois (les notes des tâches et les visites sont lues sur la
  fenêtre entière) : après 3 mois de suite sous 70, repris dès le mois suivant ; le premier mois revenu à 80 compte de
  nouveau pour le Master ; un mois sans score casse la suite et ne rend pas le magasin. Repris : son 1 % du mois et
  son bonus (les mois repris du trimestre) reviennent à la marque ; « 0 € (repris par le siège) » en rouge (Sam : « mettre 0 (repris par le siège) ») dans Rémunération
  et sur la page du Master (`r-repris.png`). 70, 3 et 80 se changent sur la page du rôle (`mastersRole`). Les actions
  fantômes sortent de la page du rôle (« on retire »), l'écran Rémunération les garde.
