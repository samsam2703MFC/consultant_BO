# Créer un post du siège avec Trooper, pour tous les magasins (maquette, 17/12/2026)

Demande de Sam :
- « est-ce que tu peux adapter les agents comme dans les franchisés au niveau du layout ? » ;
- « pour que la structure soit la même sauf que je puisse directement faire les posts dans les langues demandées pour
  tous les magasins ».

Ses choix : l'écran va dans **Marketing › Créer un post**, et un post part sur **chaque Page de magasin**.

**Codé le 17/12/2026** (« Coder la maquette ») : `api/social/src/assistantsiege.php` (routes `/siege/assistant…`),
`src/views/social/CreerPostSiege.tsx`, `TrooperSiege.tsx`, `trooper-siege.css`, `src/lib/social/api-trooper-siege.ts` ;
recette `api/social/bin/tests.php`, bloc « Créer un post du siège ».

| Fichier | Écran |
|---|---|
| `1-avant.png` | Aujourd'hui : « Créer un post » du siège, l'éditeur seul. C'est l'écran réel, servi en local avec la base de test. |
| `2-apres-trooper.png` | Après, onglet **Trooper**. Même structure que chez le franchisé, avec une carte « Pour quels magasins ? » en plus (tous cochés, la langue de chaque Page). |
| `3-apres-propositions.png` | Après, onglet **Ses propositions**. Une carte par jour. Chaque carte a une rangée de magasins : on touche un magasin pour voir son post, dans sa langue, à son prix, avec son visuel. |
| `planche.png` | Les trois écrans ensemble. |
| `4-code-trooper.png` | **Codé**, onglet Trooper : quatre magasins, Gosselies grisé (pas de Page reliée), 3 posts, 3 jours, une idée. |
| `5-code-propositions.png` | **Codé**, Ses propositions : chaque aperçu est rendu par le serveur (texte du modèle et visuel), Halle en néerlandais à 4,20 €, Corbais en français. |
| `planche-code.png` | Les deux écrans codés. |

## Ce qui est repris du franchisé

- Les onglets **Trooper · Ses propositions · Moi-même**. « Moi-même » est l'éditeur actuel du siège, inchangé.
- Le panneau de Trooper à droite : portrait, phrase, réponse écrite ou au micro, écoute, budget.
- Les cartes « Combien de posts ? », « Pour quels jours ? » et « Une idée en tête ? ».
- Sur chaque proposition : « Modifier », « Autre idée » et ×.

## Ce qui change pour le siège

- **Pour quels magasins ?** Tous les magasins par défaut ; on peut en retirer.
- **La langue.** Chaque magasin reçoit son post dans la langue de sa Page (Halle en néerlandais), à son prix (TF Buddy)
  et avec son visuel au modèle du réseau. C'est ce que fait déjà Troop avec les modèles (`POST /integration/posts`
  avec `modele`).
- **Le calendrier.** C'est celui du siège : ni délai, ni quota, ni validation. Le PDG confirme en programmant :
  « Programmer les 3 posts · 12 publications » pour 3 posts sur 4 magasins.
- **La vérification.** Chaque post programmé passe par la vérification du community manager de la marque, pour
  information (`verification-cm-information`).

## Ce que le code fait autrement que la maquette

- **Facebook seulement.** Les posts de Troop par modèle ne partent que sur Facebook (`socTroopProgrammer`) : la carte
  dit « 07:30 · Facebook », pas « Facebook + Instagram », et le bouton compte 1 publication par magasin et par post.
- **Le visuel** est celui que le serveur dessine pour le modèle (`socVisModele`), au prix et dans la langue du magasin,
  pas les photos de la maquette.
- **Un magasin sans Page Facebook reliée** est grisé dans « Pour quels magasins ? ». Sur une proposition, un magasin qui
  ne vend pas le produit est barré, avec la raison au survol ; le post part sans lui.
- **Le catalogue** proposé à Trooper est celui que tous les magasins choisis ont en commun : pas de produit qu'un
  magasin ne vend pas.
- **« Modifier »** change l'heure (06:00–22:00) et la phrase du modèle quand il en a une ; le reste suit le modèle.
- **Trooper est connu de Troop comme la « boutique » `siege`** du client `atelier-by` : son budget est à lui, sans
  quota de la semaine.
- **La vérification** du community manager de la marque relit ces posts dans sa portée « Trooper » (identifiant
  `troop-`), pour information.

## À savoir

- Les propositions et les phrases de Trooper sont des exemples.
- Les visuels sont ceux de la maquette du 04/12/2026 (`../assistant-community-manager`) : les dates écrites dans les
  visuels ne sont pas celles des propositions.
- Les magasins sont ceux de la base de test.
- Commandes : `node capturer.cjs avant | apres | planche`. Elles demandent `npx vite` dans `marketing/app` et les deux
  API en local (voir l'en-tête de `capturer.cjs`).
- Les captures du code : `node capturer.cjs code | planche-code`, avec l'API Social servie par le banc
  `banc/router.php`. Le banc prend l'API réelle, simule Troop et pose des Pages et des catalogues dans une base
  `*_test` seulement ; il refuse toute autre base. Ce ne sont pas des données du module.
