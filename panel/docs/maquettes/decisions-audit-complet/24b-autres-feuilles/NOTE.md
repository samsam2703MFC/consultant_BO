# 24b · Les couleurs et les ombres en dur des autres feuilles du dashboard

**La demande de Sam (09/12/2026)** : « oui fais les autres feuilles aussi » — la décision 24, close pour `dashboard.css`
(`../24-couleurs-ombres-en-dur/NOTE.md`), prolongée aux autres feuilles du dashboard (`panel/public/dashboard/*.css` sauf
`dashboard.css`), et le retrait des règles mortes. La méthode est celle de 24, sans changement : les a, les c et les b à
ΔE ≤ 2 (dont le jeton a le rôle) se codent ; les d d'identification restent, notés avec leur raison ; un b à ΔE > 2 ne se
code pas, il va sur la planche avec le jeton proposé ; pas de `color-mix` ; une preuve avant / après au banc.

**Codé le 10/12/2026 : les 8 valeurs laissées, sur l'accord de Sam (« Yes »)** à la recommandation de chacune : le bord
d'une couverture au survol → l'encre à 28 % (`formation.css`) ; la place vide d'une page libre → `--faint`, le fond du livre
en plein écran → l'encre à 62 % (`catalogue.css`) ; le prix barré, la disponibilité et le pied de page **rendus à la charte** :
`var(--i55)`, `var(--i72)`, que `catalogue.js` pose avec `--i18` (`encreTransparences` : l'encre de la page, son opacité ×
0,55, 0,72 ; avec l'encre par défaut `#241C1A`, le rendu est celui d'avant, à l'octet) ; le survol de la bascule de
Commandes → `--prize-soft` ; le paiement en cours chez Stripe → l'encre (`redevances.css`) ; l'ombre du tiroir de la tournée
→ un filet `border-left: 1px solid var(--line)`, comme `.cnq-tir` (`livraison.css`). Leurs `permises` sont retirées.

**Codé le 09/12/2026 : les lots A, B et C.** Lot C ci-dessous ; lot A (13 feuilles, 65 valeurs) dans `lotA.md`, lot B (11
feuilles, 90 valeurs, le `color-mix` du catalogue remplacé) dans `lotB.md`. Les 37 feuilles sont faites au garde-fou. **Pour
Sam** : 8 valeurs à ΔE > 2 laissées en dur, avec la recommandation de chacune — `planche-lotC-b.png` (1), `planche-lotB-c.png`
(5), `planche-lotA-d.png` (2).

## Le relevé (l'état de l'étude, avant les lots)

`releve.json`, écrit par `AVANT=7d9b3ab68 node relever.cjs` (lit les feuilles au commit d'avant les lots ; `--verifier` dit
si le fichier est encore à jour). Le script réutilise ceux de 24 : `css.cjs` (la lecture, le ΔE 2000) et `relever.cjs`
(le classement, les ombres, le rôle ; il exporte maintenant `genre`, `role`, `SEUIL_B`). Pour chaque couleur : la
feuille, le lot, la ligne, le sélecteur, la propriété, la classe, le jeton (ou le plus proche), le ΔE, le genre (texte,
fond, filet, ombre), l'avertissement de rôle, le commentaire de section et ce qui est proposé (`faire` : coder, planche,
garder ; `propose`, `pourquoi`). Un noir en transparence a son ΔE face à l'encre posé sur blanc, et sur ses fonds réels
quand on les connaît (les couvertures des manuels). L'ombre d'un texte sur photo est gardée (Sam, décision 24).

**37 feuilles, 349 couleurs en dur hors blanc** (et 380 blancs ; la recherche de texte de l'audit n'en voit que 89, les hex
hors blanc : le reste est en `rgba()`), **63 ombres** (dont 15 portées et 1 de texte), **1 `color-mix`**.

| Lot | Feuilles | Couleurs | a | b (≤ 2 / > 2) | c (dont dérivées du §3, noirs) | d | à coder | planche | gardées |
|---|---|---|---|---|---|---|---|---|---|
| A | 13 | 155 | 10 (6 replis) | 1 (1 / 0) | 140 (40, 5) | 4 | 65 | 0 | 90 |
| B | 11 | 162 | 37 (10 replis) | 7 (5 / 2) | 103 (23, 15) | 15 | 100 | 4 | 58 |
| C | 13 | 32 | 6 (6 replis) | 0 | 21 (17, 3) | 5 | 22 | 1 | 9 |
| **Tout** | **37** | **349** | **53** | **8 (6 / 2)** | **264 (80, 23)** | **24** | **187** | **5** | **157** |

« Gardées » : surtout les autres opacités d'un jeton en `rgba()` (permises par la règle) et les d d'identification.
Les d `#6f1622` (le survol de l'action principale) sont comptés « à coder » : ils ont leur jeton, `--accent-hover`.

**Le découpage, sur des feuilles disjointes** (`LOTS` dans `relever.cjs`) :
- **Lot A** — `equipe` (80), `boite` (32), `coffre` (16), `parametres` (10), `automatisations` (3), `livraison` (3),
  `preparation` (4), `achats` (2), `reglages` (2), `concurrents` (1), `production-tfb` (1), `redevances` (1), `tresorerie`
  (0 couleur, 3 ombres).
- **Lot B** — `catalogue` (70), `offres` (27), `commandes` (23), `marketing` (9), `clients` (8), `bundles` (7), `analyse` (6),
  `bon` (5), `rapports` (5), `boutique` (1), `qrcodes` (1).
- **Lot C** — `formation` (14), `seformer` (5), `tutos` (4), `barre` (6), `doc` (1), `api-index` (2), et les feuilles non
  nommées : `assistance`, `caisse`, `campagnes` (1 liseré), `factures`, `frais`, `personnel`, `produits` (0 couleur).

**Les PDF et l'impression.** Aucune feuille du dashboard n'entre dans un PDF : les documents (`doc_magasin.php`,
`daDocumentHtml`…) ont leurs styles à eux, et aucun PHP ne lit une feuille du dashboard. `doc.css` n'est que l'aperçu
(le voile, la fenêtre, le cadre). Ont un rendu imprimé : `analyse`, `barre`, `concurrents`, `livraison` (`@media print`) et
`catalogue` (le catalogue imprimé, en mm) — **le seul `color-mix` est là** (`catalogue.css:699`, `.cat-allegend`, le filet de
la légende à 18 % de l'encre de la page) : au lot B, à écrire en `rgba()` avant de marquer la feuille faite.

## Le garde-fou commun : `php panel/bin/tests_couleurs_feuilles.php`

- **La règle** est celle de `dashboard.css`, mise en commun dans `panel/bin/couleurs_commun.php` (la lecture d'une feuille,
  les couleurs d'une valeur, les jetons, `ccdDeTrop()`) ; `tests_couleurs_dashboard.php` le charge et vérifie exactement la
  même chose (sortie identique, 30 ok, comparée ligne à ligne avant / après la mise en commun). Une feuille faite ne garde en
  dur que le blanc, une autre opacité d'un jeton en `rgba()` (dont `rgba(179, 38, 30, 0.07)`, le survol destructeur du §3,
  qui n'a pas de jeton : une opacité de `--danger`) et ses `PERMISES` ; jamais de `color-mix()`.
- **Les données d'une feuille vivent dans un fichier à elle** : `panel/bin/couleurs_feuilles/<feuille>.php` renvoie
  `['lot' => 'A'|'B'|'C', 'faite' => bool, 'permises' => [valeur => raison], 'retirees' => [classe => raison]]` (`retirees`
  facultatif : les classes des règles mortes retirées, qui ne doivent pas revenir). Les 37 fichiers existent ; ceux des lots A
  et B sont à `'faite' => false` : la feuille est seulement comptée (« pas encore faite, N couleurs de trop »).
- **Pour qu'un lot s'y ajoute** : il n'écrit que les fichiers de ses feuilles — `'faite' => true`, ses `PERMISES` (clé
  `#RRGGBB` en capitales ou `rgba(r, g, b, a)`, comme `ccdCle`), chacune avec sa raison — et le test doit être vert. Il ne
  touche ni `tests_couleurs_feuilles.php`, ni `couleurs_commun.php`, ni les fichiers de l'autre lot : deux lots travaillent
  en parallèle sans conflit. Une feuille neuve sans fichier, un fichier sans feuille, une valeur permise qui n'est plus dans
  sa feuille font échouer le test. Pour la même raison, chaque lot écrit sa part de l'étude dans un fichier à lui de ce
  dossier (`NOTE-lotA.md`, `comparaison-lotA.json`, `planche-lotA.png`…) plutôt que dans cette note ; la ligne de
  `panel/CLAUDE.md` se met à jour à la fusion.
- Le test vérifie aussi que les règles mortes retirées de `dashboard.css` (plus bas) ne reviennent pas.

## Codé le 09/12/2026 : le lot C

13 feuilles marquées faites (7 n'ont aucune couleur). **22 valeurs au jeton, rendu inchangé sauf une** :
- `barre.css` : les 6 replis de variables que `global.css` définit toujours (`var(--paper, #f7f3ed)` ×3, `var(--faint,
  #9a948c)` ×2, `var(--muted-2, #5c5852)`) retirés — ils ne servaient jamais.
- les couleurs dérivées du §3, à leur jeton de teinte (même valeur) : `rgba(63,122,82,.12)` → `--green-soft` (formation ×4,
  api-index) ; `rgba(141,29,44,.08)` → `--accent-soft-2` (le « nouveau » de formation, la ligne choisie de la méga-barre) ;
  les voiles `rgba(24,18,20,.42)` → `--veil` (le lecteur en tiroir, le lecteur des vidéos, l'aperçu des documents) ; le
  survol bordeaux `#6f1622` → `--accent-hover` ×5 (la photo du jour, le carré des vidéos, l'icône du titre).
- le bord des couvertures des manuels `.fs-man-c` `rgba(0,0,0,.07)` → l'encre à 7 %, `rgba(28, 26, 23, 0.07)` (le noir pur
  n'est pas du système, §2) : ΔE 0,8 au plus sur les six couvertures.

**Gardées**, permises par la règle : `rgba(179,38,30,.07)` ×2 (les messages d'erreur, une opacité de `--danger` sans jeton),
`--green` à 50 % et 20 % (les cases du suivi de l'équipe), `--stop` à 35 % ×2 (les points critiques), l'encre à 12 % et 32 %
(le voile léger de la méga-barre, le fond de la fenêtre « API »). **Dans les `PERMISES` de `formation.php`** : l'ombre du jour
écrit en blanc sur la photo du jour, `rgba(0,0,0,.6)` (Sam, décision 24 : les textes sur photo gardent leur ombre), et la
valeur laissée pour Sam ci-dessous.

**Preuve** (`capturer-lotC.cjs`, `comparaison-lotC.json` ; avant = 7d9b3ab68 ; les six feuilles et `dashboard.css` servis
depuis l'avant ou l'arbre, 1280 × 900 à l'échelle 2) : **16 écrans, 15 identiques à l'octet** — l'accueil de Formations et
suivi, la méga-barre (recherche et ligne choisie), le lecteur en tiroir, le dossier, une formation ouverte, le message
d'ajout, la photo du jour au survol, le carré des vidéos au survol, le lecteur des vidéos, l'icône du titre au survol, la
barre du haut (survol, bulle d'une micro-icône, panneau de recherche), la fenêtre « API », l'aperçu d'un document, la journée
au téléphone (iPhone 13). Seuls changent les manuels à feuilleter : 26 850 points, **2 / 255 au plus** (le bord des
couvertures). 18 des 20 règles changées (22 valeurs) sont à un écran du banc (pas `.fs-ok`, ni `.bar-res:hover, .bar-res.on` :
même valeur, rendu inchangé par construction). Dans la fenêtre « API », la durée mesurée d'un appel change d'une ouverture à
l'autre : elle est posée à 40 ms des deux côtés avant la capture (seul texte touché). Aucune erreur de page.
`panel/bin/tests_documents.php` (D4) attendait le voile de l'aperçu écrit en dur : il attend maintenant `var(--veil)`, la même
valeur. **Planche** : `planche-lotC-a.png` et `planche-lotC-b.png` (6 463 et 6 567 px) — chaque écran avant à gauche, après à droite,
puis le bord des couvertures agrandi, puis la valeur laissée.

## Pour Sam (planche-lotC-b.png, en bas)

Une seule valeur à ΔE > 2, laissée en dur : **le bord d'une couverture de manuel au survol** (`.fs-man-c:hover`,
`formation.css:175`), `rgba(0,0,0,.28)` → l'encre à 28 %, `rgba(28, 26, 23, 0.28)` : ΔE 1,9 sur blanc, mais 2,6 sur la
couverture noire des Standards, 2,4 sur le brun des Checklists, 2,3 sur le pêche. **Recommandé : l'encre à 28 %** (un filet
d'un point, au survol seulement ; l'écart ne se voit qu'agrandi). Montré « aujourd'hui / proposé » sur la couverture noire.

## Les règles mortes

**Retirées de `dashboard.css`** (14 lignes, 26 règles : la journée au téléphone) : `.jm-leg` (la légende) et `.jm-r` (la rangée des
contrôles), demandées ; et, du même bloc, les cuissons `.jm-c` puis `.jm-cl`, mortes elles aussi. **Preuve** :
`git grep -nIE "jm-(leg|r|c|cl)([^a-z0-9_-]|$)" -- ':!*.sql'` ne trouve, hors de `dashboard.css`, que les notes et le
relevé de la décision 24 et un commentaire de `dashboard.js` (l. 3877 : « Les cuissons … sont retirées le 19/11/2026 … leur
code est dans l'historique (git log -S "jm-cl") ») ; aucune classe `jm-` n'est composée d'une variable
(`git grep -nIE "jm-['\"\`]|['\"]jm-['\"] *\+|jm-\$\{"` : rien) ; les classes `jm-` que le code écrit sont `jm-ax`, `jm-g`,
`jm-l`, `jm-nc`, `jm-now`, `jm-t`, `jm-vide`, `jm-z` (et `jm`). Le `git grep` sans `-I` trouve aussi « jm-r » dans les octets
d'une image (`formation/docs/maquettes/formation-continue/06-manuel-nouveau-produit.png`) : pas un texte. Les couleurs
de ces règles qui restent ailleurs (`#3B3631`, `#5F6F86` : `.jm-l`) gardent leurs `PERMISES` ; `tests_couleurs_dashboard.php`
reste à 30 ok. Rendu : la journée au téléphone identique à l'octet. `tests_couleurs_feuilles.php` vérifie qu'elles ne
reviennent pas.

**Gardées** : `.ma-bars` n'est pas morte — `maBarres()` (`dashboard.js:1325`) l'écrit, appelée deux fois (l. 1429, 1550 : les
petites barres des tuiles du téléphone). `.db-fz .hs` non plus : `marketing/docs/maquettes/canaux-offres/a.html`, `b.html`
et `contexte-dashboard.html` écrivent `db-fz` / `hs` et chargent `dashboard.css` (une règle écrite par une maquette n'est
pas morte).

**Dans les feuilles du lot C** : aucune règle morte. La seule classe qu'aucun texte ne contient en entier, `.sf-ac-quoi`
(`seformer.css:88`), est écrite par une variable : `` `sf-ac-${k}` `` avec `k` de `AC_LIGNES` (`'quoi'`, …), `seformer.js`.

## Pour les lots A et B (ce que le relevé a vu)

- **Lot B** : le `color-mix` de `catalogue.css:699` ; deux b à ΔE > 2 pour la planche (`catalogue.css:831` `.mep-vide`
  `#C9C1B5` → `--faint`, 4,2 ; `commandes.css:28` `.pco-bascule button:hover` `#FBEBDB` → `--prize-soft`, 4) et deux
  transparences d'un presque `--ink` (`rgba(36,28,26,.55)`, `.62`, ΔE 2,5 et 2,6 sur blanc) ; deux b à ΔE ≤ 2 dont le jeton
  n'a pas le rôle (`catalogue.css:839` `#F0EBE4` ≈ `--chip` pour un filet, `clients.css:408` `#e6dfd3` ≈ `--line` pour un
  fond) ; les replis `var(--color-surface,#fff)` de `bon.css` comptent (des replis d'une variable définie).
- **Les deux lots** : les noirs en transparence (5 et 15) se jugent sur leur fond réel ; deux ombres écrites
  `0 1px 2px rgba(0, 0, 0, 0.08)` (`analyse.css:131`, `commandes.css:231`) sont `--shadow-seg` (le relevé de 24 ne la
  reconnaît qu'écrite `.08`) ; 15 ombres portées en tout (les poignées d'interrupteur, un tiroir, le livre du catalogue…) ;
  7 règles dont la classe n'est écrite nulle part en entier (`equipe.css` `.eqp-alerte`, `marketing.css` `.mm-ok`, `.mm-c`,
  `.mm-cj.auj`, `.mm-cp.valide`, `rapports.css` `.rpt-g-moi-p`) : un indice, à prouver par un `git grep` (variables comprises).

## Incertain

- Les survols ne sont capturés que là où le banc les montre ; `.fs-ok` (la photo du jour déjà faite) et `.bar-res.on` ne
  sont à aucun écran du banc : même valeur, rendu inchangé par construction.
- `--accent-soft-2` est nommé « fond de l'entrée active du rail » ; il sert ici à l'étiquette « nouveau » et à la ligne
  choisie de la méga-barre : la même valeur qu'avant, le nom du jeton suit sa valeur, pas tout à fait son rôle.
- Le seuil ΔE 2 se juge sur le fond réel ; pour une transparence posée sur un fond inconnu, le relevé le mesure sur blanc.
- Données : la fausse API du tournage (`panel/tools/videos/mock.js`, « Magasin démo »), fictive.
