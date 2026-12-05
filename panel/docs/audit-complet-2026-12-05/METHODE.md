# Audit complet du dashboard magasin — méthode (05/12/2026)

Demande de Sam (05/12/2026) : « faire un audit complet et profond (sous-fonction, fonction, sous-formulaire,
formulaire) : que tout est fonctionnel, au bon design system… tester toutes les fonctions, chercher les bugs, les
améliorations ».

Le périmètre est le dashboard magasin (`/dashboard`) et ses applications : la production (`/production`), la tablette
(`/tablette`), l'app employés (`/employee`), le résultat au téléphone (`/resultat-mobile`) et le questionnaire des bureaux
(`/bureau`). Il est découpé en neuf parts, une par rapport (`<n>-<part>.md`).

Les audits du 04/12/2026 restent la référence de la comparaison avec le panel TF Buddy :
- `../audit-reprise-2026-12-04/` ;
- `../audit-fonctionnel-2026-12-04/` (sa synthèse `LISEZMOI.md` donne les bloquants corrigés et les points décidés).

Celui-ci a un autre but : chaque fonction est essayée, et le code, l'écran et le design system sont relus.

## Ce que chaque part fait

1. **Inventaire.** Toutes les pages, onglets, formulaires et sous-formulaires de la part, et chaque fonction derrière :
   - le bouton ou le champ ;
   - la route du dashboard ;
   - la fonction PHP ;
   - l'appel à TF Buddy ou à la base.
2. **Essai, fonction par fonction.**
   - Le geste normal.
   - Les cas limites : champ vide, valeur trop grande, décimale, caractères spéciaux, double clic.
   - Les erreurs : TF Buddy refuse, ne répond pas ; compte du magasin absent ou expiré ; jeton d'un autre magasin.
   - L'état vide et le chargement.
   - Le corps de chaque écriture, lu à son arrivée au banc.
3. **Le code.** Les fonctions PHP et JS de la part sont relues ligne à ligne. On y cherche :
   - les erreurs de calcul, d'arrondi, de date et de fuseau ;
   - les cas non traités ;
   - les fuites : un secret, ou une donnée d'un autre magasin, qui sortirait ;
   - les écritures qui ne passeraient pas par le compte du magasin ;
   - les erreurs JS de la console.
4. **Le design system** (`docs/DESIGN_SYSTEM.md`, sa checklist §12 et §13.7 pour les documents), et les règles de Sam :
   - pas de badge ni de pastille, des rectangles aux coins arrondis à la place ;
   - jamais de bande de couleur sur le bord d'une carte ;
   - l'état dit par la couleur du texte (ou un point de 8 px) ;
   - peu de texte, un petit tableau plutôt qu'un empilement ;
   - les jetons de couleur, les deux graisses de Gotham, les boutons et les champs du système ;
   - le français ;
   - le téléphone (390 × 844) pour les pages qui y sont.
5. **Les améliorations** : ce qui ferait gagner du temps au magasin, ce qui manque, ce qui est confus.

## Comment c'est vérifié

- **Au banc.** Le vrai écran et le vrai serveur, devant un TF Buddy simulé
  (`../maquettes/clients-panel/banc/banc.php`, données fictives). Les écritures y sont gardées
  (`banc-*-ecrit.json`) ; le compte du magasin se connecte avec le PIN 4321 et le code SMS 000000.
- **Le site assemblé en local.** `shared/bin/assembler_public.php` construit le site ; Playwright envoie les routes
  simulées au banc et les autres lectures au cockpit en ligne (voir `../maquettes/caisse/capturer-code.cjs`).
- **Une base de TEST locale.** MariaDB, une base par part, avec le schéma et les migrations. Elle sert aux fonctions qui
  écrivent dans la base du cockpit, et aux tests PHP qui demandent `COCKPIT_DB_NAME`.
- **Sur les vraies données, en lecture seule.** Le cockpit en ligne, en GET seulement : toute autre méthode est bloquée
  dans le navigateur. Les captures qui montrent de vraies données restent hors du dépôt.
- **Les tests existants de la part** (`panel/bin/tests_*.php`).

## Les repères des rapports

- **Le verdict d'une fonction** : `ok` · `bug` · `design` (écart au design system) · `amélioration` · `pas testé` (avec
  la raison).
- **La preuve** :
  - « vu au banc » ;
  - « vu en réel » (GET) ;
  - « test » (un script lancé) ;
  - « code » (la ligne exacte).

  Un bug n'est compté que reproduit, ou démontré par la ligne de code ; sinon il est « à vérifier ».
- **La gravité d'un bug** :
  - **bloquant** : une fonction ne marche pas, un chiffre est faux, un secret ou la donnée d'un autre magasin sort, ou
    une écriture part au mauvais compte ;
  - **majeur** : elle marche mal dans un cas courant, avec un message trompeur, une saisie perdue ou un geste cassé ;
  - **mineur** : un cas rare, ou un défaut sans conséquence sur les données.
- **Les décisions du 04/12/2026** (table « Les points à décider » de `../audit-fonctionnel-2026-12-04/LISEZMOI.md`) ne
  sont pas des bugs. Un correctif du 04/12 qui ne tient plus en est un : c'est une régression.

## Règles tenues pendant l'audit

- Aucune écriture dans TF Buddy ni dans le cockpit en ligne. Aucun serveur local ne parle au vrai TF Buddy : le proxy de
  la session l'authentifie, une écriture y partirait pour de vrai. Les écritures ne s'essaient qu'au banc et dans la base
  de TEST.
- Aucun secret n'est lu ni recopié (mots de passe, PIN, clés, jetons, coordonnées bancaires).
- Aucune donnée personnelle réelle dans les rapports ni dans les captures du dépôt. Un ticket ou une facture réels sont
  cités par leur numéro, leur magasin et leurs montants.
- Le code n'est pas modifié : l'audit propose, Sam valide, puis une maquette avant / après précède chaque correctif.
