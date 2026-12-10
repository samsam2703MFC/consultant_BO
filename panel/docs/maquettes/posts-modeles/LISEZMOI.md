# Six modèles de posts et leurs vues — maquette

Sam, 10/12/2026, devant la maquette du brief (`../assistant-cm-brief/`) : « c'est pas mal, le style est correct ; par
contre, de cette qualité-là je devrais avoir 5-6 sortes de templates et de vues (fais un screenshot mock up) ».

**Avant** : un seul dessin de post (`../assistant-cm-brief/apres-3-posts-sans-prix.png`, le dessin de Trooper en 4:5,
`socVaPost` du Marketing), seul le fond change (Crème, Ruby, Abricot, Noir).

**Après** : six modèles, chacun avec son but, et quatre vues d'un même post.

| Capture | Ce qu'elle montre |
|---|---|
| `apres-1-modeles.png` | Les six modèles, en 4:5, sans prix, aux textes de Halle (NL) |
| `apres-2-vues.png` | « En vitrine » en post 4:5, carré 1:1 (avec le prix : la pastille), story 9:16, carrousel |

Les photos sont celles du webshop de Halle (`webshop_image` de TF Buddy), détourées. Chaque visuel est dessiné à sa
vraie taille (1080 × 1350, 1080 × 1080, 1080 × 1920) puis réduit : ce que le Marketing devra composer.

## Les six modèles

1. **En vitrine** — un produit, sa photo détourée, crème et cadre ruby · faire venir en magasin.
2. **Plein cadre** — la photo en grand, le texte sur le crème dessous · montrer le produit.
3. **La sélection** — trois produits d'une gamme ou d'une campagne · la gamme du moment (aussi en carrousel).
4. **La promotion** — fond ruby, la remise ou l'offre en très grand · faire connaître une promotion.
5. **Le mot du boulanger** — fond abricot, une phrase en écriture, le produit en petit · raconter, fidéliser.
6. **Le rendez-vous** — fond noir, un jour, une heure, une raison de venir · un événement (dégustation…).

Sans prix, rien du prix n'apparaît ; avec le prix, la pastille revient sur 1, 2 et 3 (4 garde sa remise ou son offre).

## Les vues

- **Post 4:5** : le fil Facebook et Instagram (ce qui part aujourd'hui).
- **Carré 1:1** : le même dessin resserré.
- **Story 9:16** : 24 h, sans texte de post ni lien. *Pas dans le parcours de l'agent aujourd'hui.*
- **Carrousel** : 2 à 10 images, une par produit, un seul post (« 1 van 3 »). *Pas dans le parcours aujourd'hui.*

Dans le brief (`../assistant-cm-brief/`), une ligne de plus : **« Le style »** — un ou plusieurs modèles (le community
manager les alterne et propose celui qui sert le but), puis le format.

## À décider

1. Les six modèles : tous, ou lesquels ?
2. Les vues : 4:5 seul d'abord, ou aussi carré, story et carrousel (la story et le carrousel demandent une publication
   Meta différente au Marketing) ?
3. « Le style » devient-il une ligne du brief (recommandé : oui, « au choix de l'agent » par défaut) ?

Rejouer : `node capturer.cjs` (le banc ouvre `maquette.html` et `?v=vues`).

## Code (10/12/2026, Sam : « Six modèles en 4:5 »)

Les six modèles, en 4:5 seulement, dessinés par le Marketing (`marketing/app/api/social/src/visuel_affiche.php`,
`SOC_VA_STYLES`) : En vitrine, Plein cadre (l'étiquette crème derrière le logo), La sélection, La promotion, Le mot du
boulanger (les phrases par défaut sont proposées ici, le réseau peut les remplacer), Le rendez-vous. « Le style » est une
ligne du brief, « au choix de l'agent » par défaut. Ni carré, ni story, ni carrousel. Les photos viennent d'abord de la
Médiathèque de TF Buddy (`mediateka.php`), sinon du webshop. Reste vu au banc : un léger halo clair autour d'une photo
détourée sur le fond noir.
