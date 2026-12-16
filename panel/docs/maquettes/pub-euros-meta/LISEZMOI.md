# Le budget d'un dark post, en euros payés à Meta (maquette, 12/12/2026)

Sam : « est-ce qu'on peut choisir des budgets plus petits pour les boosts ? typiquement max 5 euros par jour par post
(avec un plafond de 200 euros par mois) », puis : « en euros payés à Meta ».

## Aujourd'hui (`avant-tiroir.png`, `avant-troop.png`)

- Troop calcule deux options (`TR_BTQ_PUB`, `tr_btq_pub_budgets`, `trooper/src/boutiques.php`) : Coup de pouce (la
  moitié d'une semaine du reste du mois, 3 jours, 8 km) et Temps fort (la semaine entière, 7 jours, 15 km).
- Les montants sont des euros **montrés** (× 5) : « Coup de pouce · 75 € » = 15 € payés à Meta.
- La pub est prise au budget IA de la boutique : 500 € montrés, soit **100 € réels par mois**, pour tout (questions,
  textes, voix, affiches et pub). Un plafond pub de 200 € réels ne peut donc pas tenir dans ce budget.

## Proposé (`apres-tiroir.png`, `apres-troop.png`)

- **La pub a son propre budget, en euros réels** : 200 € par boutique et par mois, sans coefficient, à part du budget IA.
  Le budget IA (500 € montrés) ne paie plus la pub. Les pubs déjà engagées en décembre restent où elles sont.
- **Le tiroir du dark post** : le franchisé choisit un montant par jour (1, 2, 3, 4 ou 5 €) et une durée (3, 5 ou 7 jours ;
  une durée qui dépasse la fin de la promotion est grisée). Le total s'écrit dessous (« 3 € × 5 jours = 15 € »), avec les
  dates, le rayon et la portée estimée. Puis le budget pub du mois : ce qui reste sur 200 €, une barre fine (le déjà
  engagé, et ce post). Troop pré-coche le conseil du réseau.
- **Le back office de Troop › Budget** : une carte « La pub des posts, en euros payés à Meta » — plafond par post et par
  jour (5 €), plafond par boutique et par mois (200 €), montants et durées proposés, rayon, conseil ; et, par boutique,
  la pub engagée du mois, ce qui reste, le nombre de dark posts, ce qui est revenu. La colonne « Dont pub » quitte le
  tableau du budget IA.
- La boutique **lit** les plafonds, elle ne les règle pas. Le serveur refuse au-delà (5 € par jour, ce qui reste du mois).
- 1 € par jour au moins reste la règle (en deçà, Meta ne diffuse presque pas).

## À décider

1. La pub sort du budget IA et a son propre budget de 200 € réels par boutique et par mois ?
2. Le franchisé choisit montant par jour × durée (dessiné), ou trois formules toutes faites
   (par exemple 2 € × 3 jours, 3 € × 5 jours, 5 € × 7 jours) ?
3. Les montants du tiroir en euros réels (dessiné), plus en euros montrés × 5 ?

Captures : `node capturer.cjs` (écrit `apres-tiroir.png`, `avant-troop.png`, `apres-troop.png` ; `avant-tiroir.png` est
la capture du code en ligne, `posts-variations/code-5-dark.png`).

Réponse de Sam (12/12/2026) : « Oui code la maquette » — les trois points tels que dessinés.

## Code

- **Troop** (`trooper/src/boutiques.php`) : les réglages du réseau `pub.*` (5 € par jour, 200 € par mois, montants 1 à 5 €,
  durées 3, 5, 7 jours, 8 km, conseil 3 € × 5 jours), une option par montant × durée qui tient dans ce qui reste du mois
  (`n` = centimes par jour × 100 + jours), la `grille` et la pub du mois ; `pub_engager` au genre `meta`, hors du budget IA,
  422 au-dessus du plafond par jour, 402 au-delà du mois. Back office › Budget : la carte de la pub et la pub de chaque
  boutique ; la colonne « Dont pub » est retirée.
- **Marketing** (`api/social/src/pubposts.php`, `schema.php`) : `grille` relayée en camelCase, `parJour` par option, `n`
  envoyé à l'engagement ; `mar_sa_pub_post.option_n` en INT (la table existante est modifiée au premier appel).
  « Créer un post » de l'espace boutique : la même grille (`GrillePubVue`, `TrooperPost.tsx`).
- **Dashboard** (`dashboard.js`, `ipvPubGrille`) : le tiroir du dark post comme dessiné ; une durée qui ne tient pas avec le
  montant choisi est éteinte et dit pourquoi.

Gestes au banc : `node capturer-code.cjs <banc> <rendus>` (copie des gestes de `posts-variations`, la route de la pub à la
nouvelle forme ; reste 30 € dans le mois) : `code-5-dark.png` (3 € × 5 jours conseillé), `code-6-dark-petit.png`
(2 € × 3 jours). Tests : `php trooper/tests/boutiques.php`, `php marketing/app/api/social/bin/tests.php`.
