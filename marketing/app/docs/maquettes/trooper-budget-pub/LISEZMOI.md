# Maquette — Trooper propose trois budgets pub au choix (04/12/2026)

**Statut : codé le 04/12/2026** (choix A, montants calculés par Trooper, plafond affiché 500 € par mois et par boutique,
réel 100 €, en euros, pub et jetons de Trooper compris : `api/social/src/pubposts.php`, `src/views/franchise/TrooperPost.tsx`,
`docs/API_REGISTRY.md` §16). L'écran codé diffère de la maquette sur deux points : la pub tourne sur Facebook seul (la
publication Facebook de la Page est sponsorisée telle quelle), et le « Sans pub » dit la portée médiane des posts Facebook
de la boutique sur 28 jours quand Meta la donne, rien sinon.

Demande de Sam, le 04/12/2026 : « est-ce que je peux utiliser l'agent pour créer un post (comme un community manager, comme
dans Trooper), généré via le design system, et il propose 1 - 2 - 3 propositions au choix par rapport aux budgets », puis « le
budget pub, montre-moi une maquette ».

| Écran | Ce qu'il montre |
| --- | --- |
| `1-avant.png` | **En ligne**, le 04/12/2026 à 20:40 : « Créer un post » → « Avec Trooper » chez Halle, la Bûche Chocolat 4/6 personnes (19,90 €, choisie par « Autre chose ? → Un produit »), étape « Quand ». Pas de budget : le post part sans pub. Pour booster, la boutique propose ensuite un de ses posts publiés au réseau, depuis le calendrier, et le réseau décide. |
| `2-apres.png` | **Maquette** : le même écran, avec un bloc **Budget pub**. Trooper propose trois budgets côte à côte et dit lequel il prendrait : **1 · Sans pub** (0 €, vos abonnés), **2 · Coup de pouce** (15 €, 3 jours, 8 km autour de la boutique), **3 · Temps fort** (40 €, 7 jours, 15 km). Chacun dit combien de personnes il touche. Sous les trois : ce qui est engagé ce mois sur le budget pub de la boutique. Le récapitulatif reprend le budget choisi, l'aperçu passe à « Sponsorisé », le bouton devient « Programmer · pub 15 € ». |
| `planche.png` | Avant / après côte à côte. |

## Ce qui est vrai, et ce qui est un exemple

- **Vrai** : l'écran (celui servi en ligne, capturé tel quel ; l'après y ajoute le bloc dans ses propres styles), la boutique, le produit,
  son prix et son visuel, la date proposée par Trooper. Le chiffre du « Sans pub » : les huit posts Facebook de Halle du 07/11 au
  04/12/2026 ont touché entre 340 et 1.806 personnes, **environ 860** en médiane (lu en ligne, `GET /franchise/vues?jours=28`).
- **Exemple** (écrit dans l'image) : les trois montants, durées et rayons, les estimations « 2.500 à 4.000 » et « 6.000 à 10.000
  personnes », le plafond de 60 € par mois, la phrase de Trooper. À l'écran codé, les estimations seraient celles de Meta pour la
  boutique, à chaque budget (`{act}/delivery_estimate`, déjà appelé par l'assistant « Nouvelle publicité » :
  `api/social/src/pubassistant.php`, `socPubEstimation`).
- Rien n'a été programmé : la capture bloque tout envoi de post (`POST /franchise/posts`).

## Bon à savoir avant de choisir

- **Aujourd'hui**, la boutique ne choisit pas de budget. Elle *propose* au réseau de booster un post déjà publié (trois demandes en
  attente au plus, `mar_sa_boost_demande`) ; le réseau le booste depuis « Publicités Meta » ou refuse. Halle n'a fait aucune demande.
- Les pubs de Halle sur 28 jours (06/11 → 03/12/2026) ont dépensé **593,63 PLN** : le compte publicitaire lu par « Suivi de ma
  boutique » est en **złotys**, pas en euros.

## Les choix à faire

1. **Qui lance la pub, et sur quel compte.**
   - A. *(maquette)* Elle démarre avec le post, sur le compte publicitaire du réseau, dans un plafond par boutique et par mois. Pas
     d'attente ; le réseau fixe le plafond.
   - B. Le choix part en demande au réseau (comme « proposer un boost » aujourd'hui), avec le montant ; le réseau valide.
   - C. Sur le compte publicitaire de la boutique, quand elle en a un.
2. **Les trois montants.** Fixés par le réseau (les mêmes pour toutes), ou calculés par Trooper pour chaque post : selon le plafond
   qui reste, la période (fêtes, promotion), ce que la boutique vend.
3. **Le plafond par boutique et par mois** : oui ou non, et combien.
4. **La devise** : budgets affichés en euros alors que le compte Meta est en złotys (conversion à l'affichage), ou passer le compte en
   euros chez Meta.

## Comment ça marcherait (une fois choisi)

- Trooper calcule les trois budgets et demande à Meta l'estimation de chacun pour la boutique (sa position, son rayon).
- Le post est programmé comme aujourd'hui (`POST /franchise/posts`, règles de l'espace). Une fois publié, la pub est créée sur sa
  publication (le chemin « boost » existant : `spec.boost`, `socBoostCrea`), à la date et pour la durée choisies.
- La dépense se suit dans « Suivi de ma boutique » ; la règle de pause du réseau (coût par clic) s'applique.

Régénérer les captures (site en ligne, lecture seule) : `node docs/maquettes/trooper-budget-pub/generer.cjs`.
