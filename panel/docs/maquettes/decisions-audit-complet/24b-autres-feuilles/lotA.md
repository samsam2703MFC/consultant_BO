# 24b · Lot A — les 13 feuilles au jeton (09/12/2026)

La demande de Sam (09/12/2026, « oui fais les autres feuilles aussi ») et la méthode : `NOTE.md` (la méthode de la
décision 24, sans changement). Feuilles du lot : `equipe`, `boite`, `coffre`, `parametres`, `tresorerie`,
`automatisations`, `reglages`, `redevances`, `achats`, `production-tfb`, `concurrents`, `livraison`, `preparation`.
Les 13 fichiers `panel/bin/couleurs_feuilles/<feuille>.php` sont à `'faite' => true` ; `tests_couleurs_feuilles.php`
65 ok, 0 KO ; `tests_couleurs_dashboard.php` 30 ok.

## Codé : 65 valeurs (le compte du relevé)

| Feuille | Valeurs | Ce qui change |
|---|---|---|
| `equipe.css` | 26 | `rgba(63,122,82,.12)` → `--green-soft` ×4 ; `rgba(141,29,44,.05)` → `--accent-soft` ×6 ; `.08` → `--accent-soft-2` (`.eqp-mx.P`) ; le voile `.eqp-voile` → `--veil` (même valeur) ; le gris `rgba(34,34,34,x)` → l'encre `rgba(28,26,23,x)` ×12 (les filets et les fonds du planning, du mois, de la fenêtre d'un service, de l'assistant, des tâches, du graphique de la fiche ; `.eqp-mini` reste l'encre à 6 % et non `--row-line`, dont le rôle est un filet) ; `.eqp-fo-fant` `rgba(92,85,75,.08)` → `--muted-2` à 8 % `rgba(92,88,82,.08)` ; le repli `var(--line, #ece7df)` retiré |
| `coffre.css` | 13 | `--green-soft` ×4, `--accent-soft` ×2, `--accent-soft-2` ×5, le voile `.cf2-ombre` → `--veil` ; le coin plié `.cf2-ty::after` `rgba(0,0,0,.14)` → l'encre à 14 % |
| `parametres.css` | 7 | `--accent-soft-2` ×2, `--green-soft` ×2, le survol `.par-bt.prim:hover` `#6f1622` → `--accent-hover` (fond et filet) ; le repli `var(--ink,#1c1a17)` retiré |
| `boite.css` | 6 | `--accent-soft` ×3, `--green-soft`, `.bx-micro:hover` `#6f1622` → `--accent-hover` ; la poignée de `.bx-bascule` `0 1px 2px rgba(0,0,0,.2)` → la forme du §7.11, `0 1px 2px rgba(28, 26, 23, 0.25)` (comme `.eqp-switch` et `.par-sw`) |
| `preparation.css` | 4 | `var(--ko, #8D1D2C)` ×3 → `var(--accent)` (`--ko` n'est défini nulle part : le repli s'affichait, la même valeur) ; le repli de `var(--table-head, #f6f3ee)` retiré |
| `automatisations.css` | 2 | `--green-soft` ; l'onglet choisi `.au-seg button.on` → `var(--shadow-seg)` (la même ombre) |
| `livraison.css` | 2 | le voile `.ml-fond` `rgba(33,27,22,.28)` → `--veil` ; l'ombre du tiroir `.ml-tir` passe du noir à l'encre (`-12px 0 40px rgba(28, 26, 23, 0.12)`), gardée en ombre (voir plus bas) |
| `reglages.css` | 2 | les replis de `--muted-2` et de `--color-background-secondary` retirés |
| `achats.css` | 1 | le repli de `var(--line, #e6e2da)` retiré |
| `concurrents.css` | 1 | le voile `.cnq-fond` `rgba(0,0,0,.18)` → `--veil` |
| `production-tfb.css` | 1 | `var(--warn, #b7791f)` → `var(--prize)` (`--warn` n'est pas défini ; ΔE 1,99, même rôle : la case vide d'un modèle, à compléter) |
| `redevances.css`, `tresorerie.css` | 0 | (redevances : la valeur laissée pour Sam ; trésorerie : aucune couleur, ses trois têtes collées ont déjà leur filet `0 1px 0 var(--line)`) |

**Les deux voiles qui se voient.** `.cnq-fond` (noir à 18 %) et `.lv-page .ml-fond` (brun à 28 %) passent à `--veil`
(`rgba(24,18,20,.42)`), le voile du système (Sam, décision 24 : « le voile du design system »). Le fond derrière le tiroir
est plus sombre. C'est un choix de Sam, pas un b à ΔE ≤ 2 : à revenir en arrière ligne par ligne si Sam préfère le voile
léger ici.

## Gardé

- Les autres opacités d'un jeton écrites en `rgba()` avec ses trois nombres (permises par la règle) : l'accent à 25 %, 30 %,
  35 % (filets des choix et de la fenêtre d'un service), `rgba(179,38,30,.07)` (les messages d'erreur), les blancs.
- Les ombres : les poignées d'interrupteur `.eqp-switch i` et `.par-sw::after` (déjà la forme du §7.11) ; les liserés
  `inset` (une bordure qui ne décale rien) ; les filets des têtes collées (`.au-defile`, `.bx-ra-tab`, `.eqp-sem`, `.eqp-moi`,
  trésorerie) ; l'ombre portée du tiroir de la tournée `.ml-tir`, sans équivalent dans le système (voir « Pour Sam »).
- **Dans les `PERMISES`** : une seule valeur, `#1F5F8B` (`redevances.php`), avec sa raison. Les douze autres fichiers : aucune.

## Pour Sam (planche-lotA-d.png, en bas)

Deux choses laissées, montrées « aujourd'hui / proposé » :
1. **Le bleu « paiement en cours chez Stripe »**, dans la fiche d'une facture des Redevances (`.red .ast-txt.cai-bleu`,
   `redevances.css:16`, `#1f5f8b`). Le jeton le plus proche, `--chart-goal` / `--canal-web` `#1B6FA8`, est à ΔE 6,1 ; l'encre,
   à 29,8. **Recommandé : l'encre**, comme `.cai-bleu` de `caisse.css` et `reglages.css` (audit complet, part 4, D5 : le bleu
   n'est pas du système, l'état se dit par le texte). L'autre choix, `--chart-goal` (la commande « en cours » de la décision 24),
   garderait un bleu. Gardé en attendant dans les `PERMISES`.
2. **L'ombre du tiroir de la tournée** (`.lv-page .ml-tir`, `livraison.css:49`), `-12px 0 40px` à 12 % : ni `--shadow-float`
   (6px 18px, pour ce qui flotte) ni `--shadow-seg` ne la valent. **Recommandé : la retirer au profit d'un filet**
   `border-left: 1px solid var(--line)`, comme son jumeau `.cnq-tir` de Gérer les concurrents ; le voile suffit à détacher le
   tiroir de la page.

## La règle morte retirée

`equipe.css:62` `.eqp-alerte` (l'encadré or de « Responsabilités », filet `--prize` à 32 %). **Preuve** :
`git grep -nIE "eqp-alerte" -- ':!*.sql'` ne trouve, avant le retrait, que `equipe.css` lui-même, la `NOTE.md` et le
`releve.json` de 24b ; aucune classe `eqp-` n'est composée d'un nom variable qui pourrait donner `alerte` : les seules
compositions (`` `eqp-m-${…}` ``, `` `eqp-fp-${k}` ``, `data-eqp-as-…`, et les `` eqp-x${cond ? ' y' : ''} `` qui ajoutent une
autre classe) ne finissent jamais par `alerte` ; l'alerte d'un assortiment vide de Responsabilités s'écrit `.eqp-err`
(`equipe.js:262`), celle d'un téléphone manquant `.eqp-tel-alerte`. Aucune maquette ne l'écrit. `equipe.php` la note dans
`retirees` : `tests_couleurs_feuilles.php` vérifie qu'elle ne revient pas.

## Preuve au banc

`capturer-lotA.cjs` → `comparaison-lotA.json`, `planche-lotA-a.png` … `-d.png` (6 971, 6 367, 6 802, 5 136 px). Avant =
7d9b3ab68 ; les 13 feuilles servies depuis l'avant ou depuis l'arbre, le reste identique ; 1280 × 900 à l'échelle 2. Le site
assemblé avec la fausse API du tournage (`panel/tools/videos/mock.js`, Magasin démo, 19/11/2026, horloge fixe) ; pour les
Redevances, les Réglages, la Livraison, la Préparation, la Production, la Concurrence et les Achats, les appels sont
renvoyés au banc (TF Buddy simulé, magasin 3, remis à zéro avant chaque écran). Données fictives ; aucune erreur de page.

**35 écrans, 19 identiques à l'octet** : Responsabilités, les postes, les options, le mois, la fiche (ventes), un e-mail,
le briefing (survol du micro), joindre du coffre, le coffre (dates, un dossier), Paramètres, le rappel, la roue au survol,
la Trésorerie, les Redevances, les modèles des Réglages, la Préparation (supprimer, nouvelle), les Achats (appels d'offres).
Les autres :
- Mon équipe (la semaine, le jour, un service, l'assistant ×3, la matrice, l'absence, l'absence posée) : **1 / 255 au plus**
  (le gris `34,34,34` passé à l'encre).
- La boîte, messages automatiques : 1 515 points, **5 / 255** (la poignée de l'interrupteur, ΔE 1,6) ; les mails automatiques :
  491 points, 3 / 255 (même poignée).
- Le coffre (accueil, un document, le dépôt) : **4 / 255 au plus** (le coin plié des documents, le noir passé à l'encre).
- La Production, un modèle : 701 points, **11 / 255** (le filet de la case vide, `#b7791f` → `--prize`, ΔE 1,99).
- Les voiles : Gérer les concurrents, 53 / 255 sur tout l'écran — voile ancien remis, **identique à l'octet** ; la tournée
  ouverte, 36 / 255 — voile ancien remis, 75 600 points à **2 / 255** (l'ombre du tiroir passée à l'encre).

58 des 65 règles touchées sont à un écran. Pas montrées (même valeur, ou un repli jamais lu : rendu inchangé par
construction) : `.eqp-ext-l .eqp-av`, `.eqp-fp-nvt td`, `.bx-tag.vert`, `.cf2-flash.ok`, `.cf2-vi .o.ok`,
`.db-coffre-bas .n` ; et `.eqp-alerte`, retirée. La planche : chaque écran avant à gauche, après à droite, puis les b codés
agrandis (la case vide de la Production, la poignée de la boîte, une barre du planning, la fenêtre d'un service), les deux
voiles, puis les deux valeurs laissées.

**Tests** : `tests_couleurs_feuilles.php`, `tests_couleurs_dashboard.php`, `tests_noms_globaux.php`, `test_chargement.php`,
les `panel/bin/tests_*.php` et `shared/bin/tests_*.php` passent (sauf le KO connu de `tests_assistance.php`, « réunions : à
venir et passées », sans rapport ; `tests_boite_pilote.php` demande une base de test et IMAP / SMTP, non lancé). Aucun test
n'attendait une valeur en dur de ces feuilles : aucun n'a été changé.

## Incertain

- `--ko` (`preparation.css`) était peut-être pensé comme une couleur d'erreur : il n'a jamais été défini et s'affichait en
  bordeaux. Codé `--accent`, la couleur réellement vue ; si c'est une erreur, `--danger` serait le jeton, et ce serait un
  changement visible.
- `--accent-soft-2` sert ici aux lignes choisies, à la roue active et à « nouveau » : la même valeur qu'avant ; son nom suit
  sa valeur plus que son rôle (comme au lot C).
- Les survols et les états rares ne sont vus que là où le banc les montre (six règles plus haut).
