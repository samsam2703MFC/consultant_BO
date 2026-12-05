# 05 · Mon équipe › Absence ou congé : la rechute d'une maladie dans les 14 jours

**Codé le 05/12/2026 : réponse obligatoire (Sam : « 5 a »).** Serveur : `EQA_RECHUTE_JOURS`, la colonne `meme_maladie`
(`panel/src/equipe_absences.php:61`, `:94`), `eqaRang` et `eqaRechute` (`:153`, `:172`), `eqaRechutes` (`:239`), le 422
sans réponse (`:470`) ; `rechutes` au planning (`panel/src/equipe.php:776`). Écran : `absRechute`, `absRang`, `absJr`
(`panel/public/dashboard/equipe.js:1968`), la question (`:2129`), l'erreur (`:2157`), l'envoi (`:2189`) ; `.eqp-ab-mm`
(`equipe.css`). Tests : `panel/bin/tests_equipe.php:1010`. Captures au banc (`ETAPE=code`) : `code-sans-reponse.png`,
`code.png` (« Oui », 614 €), `code-non.png` (632 €). Le compte et la borne restent à confirmer par le secrétariat social.

**Décision de Sam.** `| 05 | 2 | rechute d'une maladie dans les 14 jours | oui : demander « même maladie ? » ; le compte
des jours reste à confirmer par le secrétariat social |`

**Aujourd'hui** (`avant.png`). Seul un certificat collé au précédent est une suite : `EQA_SUITE_JOURS = 1`,
`eqaDebutChaine`, `eqaDebutIncapacite`, `eqaSuites` (`panel/src/equipe_absences.php:53`, `:118`, `:151`, `:161`), lu par
la fenêtre dans `absSuite` / `absDebut` (`panel/public/dashboard/equipe.js:1964`). Après quelques jours de reprise, la
fenêtre ne demande rien et rouvre un salaire garanti entier. Camille (fictive, ouvrière, 8 h à 15,80 €/h), malade du
07 au 09/12 puis du 16 au 20/12 : 5 services à 100 %, 632 €.

**Proposé** (`apres.png` « Oui », `apres-non.png` « Non », `planche.png`).

- La question ne paraît que si le motif est « Maladie », que la personne est payée (contrat de travail) et que sa
  dernière maladie a fini de 2 à 14 jours avant le « Du » (la veille : c'est déjà une suite, sans question). Une ligne
  sous la période : **« Même maladie que du 07/12 au 09/12 ? »** puis **Oui** · **Non**.
- Le contrôle : deux `.choice-pill` (`docs/DESIGN_SYSTEM.md` §7.6, `shared/public/assets/ds/global.css`), des rectangles
  aux coins de 10 px, liseré bordeaux quand choisi. C'est le contrôle « option d'un formulaire » du design system, déjà
  dans le dashboard ; `.seg` change la vue d'une liste, `.switch` a une valeur par défaut muette : ici il faut une réponse.
- Rien n'est coché d'avance. Sans réponse (état sans image), « Poser l'absence » reste grisé et la ligne d'erreur de
  la fenêtre dit « Répondez : même maladie ? » ; les coûts sont ceux d'aujourd'hui.
- **Oui** : les jours d'incapacité déjà comptés restent comptés (les jours de calendrier de la maladie précédente, de ses
  certificats collés et de ses rechutes déjà répondues « Oui ») ; le premier jour de la rechute est le suivant. La note
  dit : « **Suite de la maladie du 07/12 au 09/12** : le mer 16 est son 4e jour, le salaire garanti continue. »
- **Non** : un nouveau salaire garanti, les chiffres d'aujourd'hui. La note dit : « **Autre maladie** : un nouveau
  salaire garanti commence le mer 16. »
- Le coût suit la réponse (carte « Maladie », tableau jour par jour, total), calculé par l'écran lui-même (`absPart`) :

| | Aujourd'hui | « Oui » | « Non » |
|---|---|---|---|
| Cas 1 · 07–09/12, rechute 16–20/12 (5 services) | 632,00 € | 614,15 € (jours 4 à 8 : le dim 20 à 85,88 %) | 632,00 € |
| Cas 2 · 07–20/12, rechute 28/12–03/01 (6 services) | 758,40 € | 196,27 € (jours 15 à 21, à 25,88 %) | 758,40 € |

  Ce sont les chiffres du rapport de correctifs, recalculés (`calcul.png`, `cas2-avant.png`, `cas2-apres.png`).
- Pour un·e employé·e (100 % pendant 30 jours), « Oui » ne change que le jour où la mutuelle prend le relais.

**À coder.**

- `panel/src/equipe_absences.php` : une constante `EQA_RECHUTE_JOURS = 14` ; la réponse gardée avec l'absence (voir
  « Incertain ») ; `eqaPeriodesMaladie` la rend avec chaque période ; une fonction pure à la place de `eqaDebutChaine`
  qui rend le rang du premier jour (jours déjà comptés + 1) en suivant les certificats collés et les « Oui » ;
  `eqaLigne`, `eqaJours`, `eqaMutuelle`, `eqaPlan` et `wr_equipe_absence` (`:379`) comptent avec ce rang ; `eqaCadre`
  lit `memeMaladie` (true, false) ; `wr_equipe_absence` refuse en 422 une rechute possible sans réponse.
- `panel/src/equipe.php`, `eqpPlanningDonnees` (`:773`) : à côté de `suites`, `rechutes` : employé → `{du, au, deja}`.
- `panel/public/dashboard/equipe.js` : `ouvrirAbsence` (`A.meme = null`, remis à zéro quand la personne ou le « Du »
  change), `absSuite` / `absDebut` (le rang), `rendAbsence` (la ligne, la phrase de la note `.eqp-ab-sg`, l'erreur),
  `absSig`, `enregistrerAbsence` (envoie `memeMaladie`), `absBrancher`. `equipe.css` : `.eqp-ab-mm` (la ligne).
- TF Buddy : la question ne lit ni n'écrit rien de plus. Lectures inchangées (`GET /shops/{id}/employees`,
  `GET /shops/{id}/schedule`). Un « Oui » qui fait passer des jours au-delà du 30e les retire du panel comme aujourd'hui
  (`DELETE /schedule/{id}`, compte du magasin seul, `eqpBonMagasin` puis `eqpEcrire`).

**Tests.** `panel/bin/tests_equipe.php` : les deux cas au centime (« Oui » 614,15 € et 196,27 €, « Non » 632,00 € et
758,40 €) ; les bornes (fin la veille : suite sans question ; 2 et 14 jours : question ; 15 : rien) ; un « Oui » après
un « Oui » ; la mutuelle au 31e jour compté ; la première maladie annulée : la rechute redevient un 1er jour ; 422 sans
réponse. Au banc : `capturer.cjs` refait les images (le banc avec `banc-absences.php`, une base de TEST).

**Incertain.**

- **Une colonne, donc une migration.** Aucune colonne de `panel_equipe_absence` ne peut porter la réponse (deux maladies
  à 7 jours d'écart peuvent être « Oui » ou « Non » ; `periode_du` ne peut pas reculer sans fausser la période affichée).
  Il faut `meme_maladie TINYINT(1) NULL` (vide : pas demandé ; 1 : oui ; 0 : non), ajoutée par `ALTER TABLE` dans
  `ensureEquipeAbsences`. Seule la réponse est gardée ; le rang se recalcule à chaque lecture. C'est une donnée de plus
  au cockpit : les absences y vivent déjà, TF Buddy n'a pas d'endroit pour elle.
- **À confirmer par le secrétariat social** : (1) le compte de « Oui » : les jours de calendrier de la première
  incapacité, sans les jours de reprise (ce que montre la maquette) ; (2) la borne : la rechute commence au plus tard
  le 14e jour après le dernier jour de la maladie précédente (le rapport de correctifs proposait 15) ; (3) qui tranche
  « Non » : de mémoire, la loi du 3 juillet 1978 présume la rechute, sauf certificat disant une autre cause (art. 73
  pour les employés, non relu ici) ; (4) les paliers de l'ouvrier·ère (100 %, 85,88 %, 25,88 %) en cas de rechute.
- **À trancher par Sam** : réponse obligatoire (proposé) ou « Oui » coché d'avance. Un « Oui » à tort baisse le coût
  affiché et, au-delà du 30e jour, retire des services du panel.
- La maquette pose la question et la phrase dans la page et réécrit `suites` dans la réponse du planning ; la règle
  (`rechute()` dans `capturer.cjs`) n'est pas dans le dashboard. Les dates (décembre 2026) se posent tant que le banc
  tourne avant le 07/01/2027.
