# Un éditeur pour le siège et le magasin (maquette, 17/12/2026)

Sam : « il faut que les deux soient les mêmes, sauf que celui qui est dans le dashboard franchisé soit bloqué sur un
magasin (id shop + langue) ». Ses choix, le même jour : **l'éditeur du siège devient l'éditeur unique** ; **le
franchisé garde les règles du réseau** (quota, délai et heures, phrase adaptée qui passe « À valider »). Rien n'est codé.

## Avant

- `avant-1-dashboard.png` : dashboard › Assistant IA › Community manager › « Préparer mes posts » (en ligne), son code à
  lui (`panel/public/dashboard/dashboard.js`, bloc `IPV`, JavaScript du dashboard).
- `avant-2-siege.png` : Marketing › Créer un post › Trooper, codé le 17/12 (`CarteSiege.tsx`, React, pas encore en ligne).
- Un troisième, pas montré : l'espace boutique › Créer un post › Trooper (`src/views/franchise/AssistantCM.tsx`), que le
  dashboard affiche dans l'onglet Réseaux sociaux du community manager.

## Après (`planche.png`, `apres-*.png`)

1. **Un seul éditeur, codé une fois** dans l'application Marketing : les questions de Trooper (réseaux, nombre de
   posts, jours, idée), puis les cartes (mise en page, fond, Prix, Promo ▾, La phrase, Les produits), puis
   « Programmer ». Le siège et le magasin ont le même écran.
2. **Le magasin est bloqué sur son magasin** (`apres-2`, `apres-4`) : pas de « Pour quels magasins ? », mais
   « Ton magasin : L'Atelier By Halle · sa Page Facebook, en néerlandais » ; pas de ligne des magasins
   dans la carte ; la phrase, le visuel et le texte directement dans sa langue (« Onze selectie »). Le magasin et la
   langue sont lus **dans la session** du franchisé, jamais dans la demande : le serveur refuse tout autre magasin.
   **Ni Instagram ni Pages de la marque dans un module du magasin** (Sam, 17/12/2026 : « pas d'Instagram et de pages
   marque dans les modules de shop ») : pas de « Sur quels réseaux ? », le post part sur la Page Facebook du magasin
   seule ; le serveur refuse Instagram et toute Page de la marque pour une session de magasin. Le siège garde le choix
   Facebook / Instagram (le compte de chaque magasin).
3. **Les règles du réseau restent pour le magasin** : le calendrier de son magasin (quota de la semaine, heures), une
   phrase changée passe « À valider », le budget IA du magasin. Le siège garde les siennes (ni quota ni validation).
4. **Ce que seul le dashboard avait entre dans l'éditeur commun** : « Le cadeau en photo · Pastille » sous un post dont
   la promotion offre un autre produit, le choix de l'illustration d'un produit, et pour le magasin
   « La publication : Post · Dark post » (son budget pub du mois ; un dark post est sur Facebook). Le calendrier et le tiroir du dashboard ne sont plus
   nécessaires : les jours se choisissent dans les questions.
5. **Dans le dashboard**, « Préparer mes posts » (et le bouton « Créer un post » du community manager) ouvrent cet
   éditeur dans l'onglet du community manager, comme l'espace boutique l'est déjà aujourd'hui. Les posts prêts du
   dashboard (`IPV`) et les cartes d'`AssistantCM` sont retirés. Le reste du community manager ne change pas : le chat,
   le message vérifié, les affiches, le plan du mois.

Mes choix, à corriger si besoin :
- **Dark post : au magasin seulement.** Il est payé par le budget pub du magasin ; au siège, la ligne n'apparaît pas.
- Les nombres du quota (« 3 posts par semaine », « 3 places sur 3 ») sont des exemples de la maquette.

## Refaire les captures

Banc de `../editeur-unique/capturer-code.cjs` (API Social réelle, Troop simulé, base `_test`), puis :

    node capturer.cjs

La version du magasin est posée dans la page de l'écran codé du siège (la maquette ne change pas le code).

## Code (17/12/2026, Sam : « Coder la maquette »)

- **Serveur** (`api/social/src/assistantmagasin.php`, branché dans `sfCmRoute`) : l'éditeur du magasin sous
  `/franchise/assistant/` — `apercu`, `produits`, `illustrations`, `pub`, `posts` — avec les réponses de l'éditeur du
  siège pour un seul magasin. Le magasin et sa langue viennent de la session (un autre magasin : 403). `posts` passe par
  le chemin du dashboard (`sfAbProgrammer` : quota, délai, heures, « À valider ») sur sa Page Facebook seule ;
  Instagram demandé : 422. `GET /franchise/assistant` dit `magasin` (nom, langue, Page). Au siège :
  `GET /siege/assistant/illustrations?produit=&magasin=`. Recette : 9 vérifications de plus (1201 ok).
- **Écran** : `TrooperSiege` (l'éditeur) prend son API (`src/lib/social/api-trooper-siege.ts` : `apiSiege` ;
  `src/lib/franchise/editeur.ts` : `apiMagasin`). Au magasin : « Ton magasin », ni magasins ni réseaux, son calendrier
  (places de la semaine), « Ta semaine : … ; une phrase changée passe « À valider » », le dark post. Pour les deux, dans
  la carte (`CarteSiege`) : le cadeau d'une promotion (En photo, Pastille) et « L'illustration ▾ ». L'espace boutique
  (`PublierView`) l'affiche à la place d'`AssistantCM` (retiré) ; « Audit Google » reste sous la bulle de Trooper.
- **Dashboard** (`panel/public/dashboard/dashboard.js`) : « Préparer mes posts » (et la fonction `fn:posts` des agents)
  ouvre Community manager › Réseaux sociaux › Créer un post, donc cet éditeur ; les posts prêts (`IPV`) ne s'ouvrent plus.
- Captures du code : `code-1-questions.png`, `code-2-cartes.png`, `code-3-carte.png` (`node capturer-code.cjs`, banc
  `banc/router.php` : la session du gérant de Halle, Troop simulé, base `_test` seulement). Sur le banc, Meta n'est pas
  connecté : « Dark post » est grisé, sa raison au survol ; la photo du webshop ne se charge pas (hors réseau du banc).
