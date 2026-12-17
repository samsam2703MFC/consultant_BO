# Créer un post du siège avec Trooper, pour tous les magasins (maquette, 17/12/2026)

Demande de Sam :
- « est-ce que tu peux adapter les agents comme dans les franchisés au niveau du layout ? » ;
- « pour que la structure soit la même sauf que je puisse directement faire les posts dans les langues demandées pour
  tous les magasins ».

Ses choix : l'écran va dans **Marketing › Créer un post**, et un post part sur **chaque Page de magasin**. Rien n'est
codé.

| Fichier | Écran |
|---|---|
| `1-avant.png` | Aujourd'hui : « Créer un post » du siège, l'éditeur seul. C'est l'écran réel, servi en local avec la base de test. |
| `2-apres-trooper.png` | Après, onglet **Trooper**. Même structure que chez le franchisé, avec une carte « Pour quels magasins ? » en plus (tous cochés, la langue de chaque Page). |
| `3-apres-propositions.png` | Après, onglet **Ses propositions**. Une carte par jour. Chaque carte a une rangée de magasins : on touche un magasin pour voir son post, dans sa langue, à son prix, avec son visuel. |
| `planche.png` | Les trois écrans ensemble. |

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

## À savoir

- Les propositions et les phrases de Trooper sont des exemples.
- Les visuels sont ceux de la maquette du 04/12/2026 (`../assistant-community-manager`) : les dates écrites dans les
  visuels ne sont pas celles des propositions.
- Les magasins sont ceux de la base de test.
- Commandes : `node capturer.cjs avant | apres | planche`. Elles demandent `npx vite` dans `marketing/app` et les deux
  API en local (voir l'en-tête de `capturer.cjs`).
