# 09 · Mois, Semaine, Opérationnel : dire qu'un jour reste sans rapport de caisse

**Codé le 05/12/2026 : `joursSansZ` à côté de `caSource`, les jours clos vendus sans Z, aujourd'hui exclu
(`resJoursSansZ`, `shared/src/resultat.php:155`, `:694` ; `/exploitation/jour`, `shared/src/endpoints.php:2825`) ; la ligne
grise sous q2 (`chrResume`, `panel/public/dashboard/dashboard.js:10241`, mots `chrSansZ` `:10247`), au Mois et à la
Semaine avec le compte (`:10291`), à l'Opérationnel sans (`:4072`).** « Provisoire » une seule fois : celui du P&L ne
vaut qu'aujourd'hui avant la fermeture (01), la ligne jamais aujourd'hui. Pas au téléphone. Tests :
`panel/bin/tests_pnl_ht.php` (« Dire qu'un jour reste sans rapport de caisse »). Captures `code*.png`
(`ETAPE=code node capturer.cjs` : `joursSansZ` compté par `resJoursSansZ`, la ligne écrite par le dashboard codé).

**Décision de Sam.** `| 09 | 3 | A2, dire la source du CA | oui : une ligne grise, seulement quand un jour reste sans Z |`

**Aujourd'hui** (`avant.png`). Le CA de chaque jour est le Z (`resCaAuZ`, `shared/src/resultat.php:98`) ; un jour dont
TF Buddy n'a pas rendu le Z garde le CA de margin-heatmap. Le serveur le sait et l'écrit déjà en texte :
- `/exploitation/periode` (Semaine, Mois) : `caSource` par magasin (`resCaSource($nZ, $nHm)`, `resultat.php:128` et
  `:639` ; les jours comptés à `:573-575`), par exemple « rapport de caisse de TF Buddy (Z) sur 17 jours, mesure du
  panel (margin-heatmap) sur 2 jours » ;
- `/exploitation/jour` (Opérationnel) : `caSource` du jour (`shared/src/endpoints.php:2792`).

L'écran ne lit pas `caSource` : le résumé du Mois et de la Semaine (`qbResume`, `panel/public/dashboard/dashboard.js:10198`,
la phrase `:10228`) et celui de l'Opérationnel (`opACorriger`, `:4006`, la phrase `:4038`) écrivent le CA sans rien dire,
avec ou sans Z.

**Proposé** (`apres.png` et les quatre autres images, magasin de démo fictif, novembre 2026, le 5 et le 17 sans Z).
- Une ligne grise sous « de chiffre d'affaires … », dans le résumé (`chrResume`), à la place de rien :
  « **2 jours sans rapport de caisse : chiffre provisoire** » ; un seul : « 1 jour sans rapport de caisse : chiffre
  provisoire » (`apres-1-jour.png`) ; à l'Opérationnel d'un jour passé, sans compte : « sans rapport de caisse : chiffre
  provisoire » (`apres-operationnel.png`). La Semaine fait de même (`apres-semaine.png`).
- Tous les jours ont leur Z : rien, la page d'aujourd'hui (`apres-sans.png`). C'est le cas courant ; la ligne ne se voit
  que pendant qu'un jour clos reste sans Z (TF Buddy muet ce jour-là, ou un jour pas encore relu).
- Aujourd'hui ne compte pas : la journée est ouverte, son Z n'est pas final (« provisoire » est déjà le mot du P&L du
  jour, décision 01).
- La ligne prend la place et le style de la seconde ligne du résumé (`.chr-q > span`, `dashboard.css:3824` : 12 px,
  `--muted`). Pas d'écart chiffré, pas de lien.

**À coder.**
- Serveur : un entier à côté de `caSource`, sans changer ce texte : `joursSansZ` = `$nHm` sans aujourd'hui
  (`resultat.php:639`), et à `/exploitation/jour` `joursSansZ` = 1 si le jour passé n'a pas de Z (`endpoints.php:2792`),
  0 pour aujourd'hui. Aucune lecture de TF Buddy de plus, rien de gardé au cockpit.
- `dashboard.js` : `qbResume` et `opACorriger` passent à `chrResume` une ligne `q3` quand `m.joursSansZ > 0` ;
  `chrResume` (`:10176`) l'écrit en `<span>` sous `q2` (déjà en gris). Le pluriel : « 1 jour », « N jours ».

**Tests.** `panel/bin/tests_pnl_ht.php`, section « le Z » : une période avec deux jours sans Z rend `joursSansZ` 2,
avec aujourd'hui sans Z rend 0 ; `/exploitation/jour` d'un jour passé sans Z rend 1. À l'écran : `capturer.cjs` (le Mois à
2, 1 et 0 jour, la Semaine, l'Opérationnel).

**Incertain.**
- Le téléphone (`/resultat-mobile`) écrit aussi le CA du jour et de la semaine ; la décision ne le cite pas. Proposé :
  la même ligne, plus tard, si Sam le veut.
- L'Année et la série des semaines (décision 07) : la source y est écrite autrement (« rapport de caisse (Z) sur N
  jours… », en haut à droite de la série). Pas de ligne grise à l'Année : un mois y garde `sales/kpis` tant que la
  moisson ne l'a pas fini.
- « chiffre provisoire » : le mot de 01 ; « mesure du panel » serait plus exact mais plus technique.
- Les images : le banc ne sert pas `/exploitation/periode` ni `/exploitation/jour` ; le vrai dashboard est ouvert sur le
  site assemblé devant l'API fictive des vidéos, ces deux réponses réécrites avec `caSource` (ce que le serveur dit
  déjà) et `joursSansZ` (proposé) pour les jours choisis. La ligne de l'après est ajoutée dans la page par
  `capturer.cjs`, à partir de `joursSansZ` ; le code du dashboard n'est pas touché. Relues : justes.
