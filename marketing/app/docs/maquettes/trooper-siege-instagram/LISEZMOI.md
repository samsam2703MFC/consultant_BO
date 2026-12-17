# Instagram dans les posts du siège (maquette, 17/12/2026)

Demande de Sam : « ajouter Instagram aux posts du siège ».

**Codé le 17/12/2026** (« Coder la maquette »), avec la proposition retenue pour l'Instagram unique :
`api/social/src/assistantsiege.php` (`instagram` par magasin, `instagramUnique`, `reseaux` à la programmation),
`src/views/social/TrooperSiege.tsx`, `src/lib/social/api-trooper-siege.ts` ; recette `api/social/bin/tests.php`,
« siège Instagram ».

| Fichier | Écran |
|---|---|
| `1-avant-trooper.png` | Aujourd'hui (en ligne), onglet Trooper : pas de choix des réseaux. |
| `2-avant-propositions.png` | Aujourd'hui, Ses propositions : « 07:30 · Facebook », 3 posts × 3 magasins = 9 publications. |
| `3-apres-trooper.png` | Après : une carte **Sur quels réseaux ?** (Facebook, Instagram, les deux cochés). |
| `4-apres-propositions.png` | Après : « Facebook + Instagram » sur chaque carte, une ligne sous le post du magasin vu (ses réseaux), « 15 publications ». |
| `planche.png` | Avant et après côte à côte. |
| `5-code-trooper.png`, `6-code-propositions.png`, `planche-code.png` | **Codé** : l'écran réel, servi par le banc (Halle et Corbais ont un compte Instagram, Sombreffe non). |

## Ce que fait l'après

- **Le compte de chaque magasin.** Le post Instagram d'un magasin part sur le compte Instagram relié à sa Page, avec le
  même visuel (son prix, sa langue) et le même texte que sur Facebook. C'est ce que fait déjà la publication du réseau
  (`socQueue`, `socPublishIg`) : le code n'ajoute que le canal `ig` aux magasins qui ont un compte.
- **Un magasin sans compte Instagram relié** reste en Facebook seulement : la carte le dit en une ligne, sans le
  retirer du post.
- **Le bouton compte les publications** : Halle et Corbais 2 chacun, Sombreffe 1, par post → 15 pour 3 posts.
- On peut décocher Instagram (ou Facebook) pour une série de posts.

## Instagram unique (retenu)

Quand le réseau n'a qu'un compte Instagram, celui de la marque (réglage `instagram_unique`), la publication envoie
un seul post Instagram sur ce compte, quel que soit le nombre de magasins. Or un post du siège a un visuel et un texte
par magasin (« 4,20 € bij L’Atelier By Halle »). Dans ce cas, pas d'Instagram pour ces posts : le bouton Instagram est
grisé et la carte le dit ; le serveur ne met jamais le canal Instagram, et refuse « Instagram seul ».

## À savoir

- Les comptes Instagram (Halle et Corbais oui, Sombreffe non) sont des exemples ; l'écran est le vrai, servi en local
  par le banc `../trooper-siege-tous-magasins/banc/router.php` ; seuls les ajouts proposés sont posés dans la page.
- Commandes : `node capturer.cjs` (avant/après), `node capturer.cjs code` (l'écran codé) ; voir son en-tête.
